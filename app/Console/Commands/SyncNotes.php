<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use League\CommonMark\Normalizer\SlugNormalizer;

/**
 * Mirrors the Obsidian vault into the site `content/` directory.
 *
 * The vault is the single source of truth: every run wipes the generated
 * markdown and rebuilds it, so deletions in the notes are reflected on the
 * site. Bodies are reproduced faithfully; only front matter, the H1 title and
 * internal `.md` links are rewritten.
 */
class SyncNotes extends Command
{
    protected $signature = 'notes:sync';

    protected $description = 'Regenerate content/ from the Obsidian notes vault';

    /** Absolute path to the vault root. */
    protected string $vault;

    /** Absolute path to the site content root. */
    protected string $content;

    /**
     * Resolution table: realpath of a source note => destination on the site.
     * Every note owns a page, so `fragment` stays null and a link lands at the
     * top of the target page; only an explicit `#heading` in a link adds one.
     *
     * @var array<string, array{route: string, fragment: string|null}>
     */
    protected array $routes = [];

    /**
     * Slugs already taken, per collection, so two notes reducing to the same
     * slug cannot silently overwrite one another.
     *
     * @var array<string, array<string, true>>
     */
    protected array $usedSlugs = [];

    /**
     * Lowercased basename => realpath, for links that use a path relative to
     * the vault root rather than to the note itself. `false` marks an
     * ambiguous basename, which we refuse to guess at.
     *
     * @var array<string, string|false>
     */
    protected array $byBasename = [];

    /**
     * Parsed source notes, keyed by realpath: front matter and the leading H1
     * already removed. Notes are read once, during planning, because link
     * rewriting needs every other note's heading before any file is written.
     * `publish` carries the note's own opt-out flag, `null` when it says
     * nothing.
     *
     * @var array<string, array{h1: string|null, body: string, publish: bool|null}|null>
     */
    protected array $notes = [];

    /** Warnings collected while parsing, printed at the end. */
    protected array $warnings = [];

    /** Same slug rules the markdown renderer uses for heading ids. */
    protected SlugNormalizer $slugNormalizer;

    public function handle(): int
    {
        $vault = (string) config('sensation.notes_path');

        if ($vault === '' || ! is_dir($vault) || ! is_readable($vault)) {
            $this->error("Notes vault is not readable: {$vault}");
            $this->line('Set SENSATION_NOTES_PATH to the Obsidian vault directory.');

            return self::FAILURE;
        }

        $this->vault = rtrim((string) realpath($vault), '/');
        $this->content = base_path('content');
        $this->slugNormalizer = new SlugNormalizer;

        $plan = $this->buildPlan();

        $counts = [];

        foreach (['pages', 'plywood', 'sailings', 'maintenance'] as $collection) {
            $this->clearCollection($collection);
            $written = 0;

            foreach ($plan[$collection] as $page) {
                if ($this->writePage($collection, $page)) {
                    $written++;
                }
            }

            $counts[$collection] = $written;
        }

        Artisan::call('cache:clear');

        foreach ($this->warnings as $warning) {
            $this->warn($warning);
        }

        $this->newLine();
        $this->info('Notes synced from '.$this->vault);

        foreach ($counts as $collection => $written) {
            $this->line(sprintf('  %-12s %d file(s)', $collection, $written));
        }

        $this->line(sprintf('  %-12s %d file(s)', 'total', array_sum($counts)));

        return self::SUCCESS;
    }

    /**
     * Walk the vault and build every page descriptor, registering each source
     * note in the resolution table first so link rewriting can consult it.
     *
     * @return array<string, array<int, array>>
     */
    protected function buildPlan(): array
    {
        $plan = ['pages' => [], 'plywood' => [], 'sailings' => [], 'maintenance' => []];

        // About.md -> content/pages/about.md
        $about = $this->vault.'/About.md';

        if (is_file($about)) {
            $plan['pages'][] = $this->register([
                'sources' => [(string) realpath($about)],
                'slug' => 'about',
                'route' => '/about',
                'order' => 1,
                'title' => 'About Sensation',
                'forceTitle' => true,
            ]);
        } else {
            $this->warnings[] = 'About.md not found at the vault root, skipping content/pages/about.md.';
        }

        // RM Sailboats/*.md -> content/plywood/{slug}.md
        foreach ($this->notesIn($this->vault.'/RM Sailboats') as $i => $path) {
            $name = basename($path, '.md');
            $slug = $this->slug($name);

            $plan['plywood'][] = $this->register([
                'sources' => [$path],
                'slug' => $slug,
                'route' => "/plywood-sailboats/{$slug}",
                'order' => $i + 1,
                'title' => $this->titleFromName($name),
                'section' => 'Plywood Sailboats',
            ]);
        }

        // Tests/*.md -> content/maintenance/{slug}.md
        foreach ($this->notesIn($this->vault.'/Tests') as $i => $path) {
            $name = basename($path, '.md');
            $slug = $this->slug($name);

            $plan['maintenance'][] = $this->register([
                'sources' => [$path],
                'slug' => $slug,
                'route' => "/maintenance/{$slug}",
                'order' => $i + 1,
                'title' => $this->titleFromName($name),
                'section' => 'Maintenance',
            ]);
        }

        // Sailings/NN. Trip/*.md -> one content/sailings/{slug}.md per note
        foreach ($this->tripDirectories() as $dir) {
            $tripName = basename($dir);
            $notes = $this->notesIn($dir);

            if ($notes === []) {
                $this->warnings[] = "Trip folder \"{$tripName}\" holds no markdown note, skipped.";

                continue;
            }

            $tripSlug = $this->slug($tripName);
            $tripTitle = $this->titleFromName($tripName);
            $tripIndex = $this->orderPrefix($tripName, 999);

            // Publish intent is declared once for the whole trip, on its
            // overview note, and inherited by every stop.
            $tripPublish = $this->tripPublishFlag($notes);

            foreach ($notes as $path) {
                $stopName = basename($path, '.md');

                // A `00.` note is the trip overview: it takes the trip slug and
                // becomes the landing page the stops hang off.
                $isOverview = str_starts_with(basename($path), '00.');

                // Stop slugs carry the trip slug: two trips can visit the same
                // harbour, and both stops live in the one collection.
                $slug = $this->uniqueSlug('sailings', $isOverview
                    ? $tripSlug
                    : $tripSlug.'-'.$this->slug($stopName));

                $plan['sailings'][] = $this->register([
                    'sources' => [$path],
                    'slug' => $slug,
                    'route' => "/sailings/{$slug}",
                    // Trips stay grouped in folder order, overview first.
                    'order' => $tripIndex * 100 + ($isOverview ? 0 : $this->orderPrefix($stopName, 99)),
                    'title' => $isOverview ? $tripTitle : $this->titleFromName($stopName),
                    // The folder names the trip, more reliably than the typo-prone
                    // H1 of the overview note.
                    'forceTitle' => $isOverview,
                    'section' => 'Sailings',
                    'publish' => $tripPublish,
                    // Grouping metadata: the overview is the chapter landing, the
                    // stops name the trip they hang off, so the site can nest them
                    // without inferring the relation from slug prefixes.
                    'chapter' => $isOverview,
                    'trip' => $isOverview ? null : $tripSlug,
                    'tripTitle' => $isOverview ? null : $tripTitle,
                ]);
            }
        }

        return $plan;
    }

    /**
     * Record the source note of a page against its destination, so links
     * between notes can be rewritten into site routes.
     */
    protected function register(array $page): array
    {
        foreach ($page['sources'] as $path) {
            $this->routes[$path] = ['route' => $page['route'], 'fragment' => null];

            $key = mb_strtolower(basename($path));
            $this->byBasename[$key] = array_key_exists($key, $this->byBasename)
                ? false
                : $path;
        }

        return $page;
    }

    /**
     * Read, cache and pre-parse a source note. Returns `null` when the file
     * cannot be read, which callers skip over.
     *
     * @return array{h1: string|null, body: string, publish: bool|null}|null
     */
    protected function note(string $path): ?array
    {
        if (array_key_exists($path, $this->notes)) {
            return $this->notes[$path];
        }

        $raw = @file_get_contents($path);

        if ($raw === false) {
            $this->warnings[] = 'Could not read '.$this->relative($path).', skipped.';

            return $this->notes[$path] = null;
        }

        $raw = $this->stripBom($raw);
        $publish = $this->publishFlag($raw);

        [$h1, $body] = $this->extractH1($this->stripFrontMatter($raw));

        return $this->notes[$path] = ['h1' => $h1, 'body' => $body, 'publish' => $publish];
    }

    /**
     * Markdown notes in a directory, sorted naturally so `NN.` prefixes give
     * a stable ascending order.
     *
     * @return array<int, string>
     */
    protected function notesIn(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }

        $files = array_filter(
            glob($dir.'/*.md') ?: [],
            fn (string $path) => is_file($path) && is_readable($path)
        );

        $files = array_map(fn (string $path) => (string) realpath($path), $files);
        natcasesort($files);

        return array_values($files);
    }

    /**
     * @return array<int, string>
     */
    protected function tripDirectories(): array
    {
        $dirs = array_filter(glob($this->vault.'/Sailings/*') ?: [], 'is_dir');
        natcasesort($dirs);

        return array_values($dirs);
    }

    /**
     * A trip publishes or hides as a whole, so the flag is read from the `00.`
     * overview note. Folders written before that convention have no overview:
     * there the first note speaks for the trip.
     *
     * @param  array<int, string>  $notes  the trip's notes, in folder order
     */
    protected function tripPublishFlag(array $notes): ?bool
    {
        $overview = null;

        foreach ($notes as $path) {
            if (str_starts_with(basename($path), '00.')) {
                $overview = $path;

                break;
            }
        }

        $note = $this->note($overview ?? $notes[0]);

        return $note['publish'] ?? null;
    }

    /**
     * Delete previously generated markdown, keeping `.gitkeep` so the empty
     * directory survives in git.
     */
    protected function clearCollection(string $collection): void
    {
        $dir = "{$this->content}/{$collection}";

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);

            return;
        }

        foreach (glob($dir.'/*.md') ?: [] as $path) {
            @unlink($path);
        }
    }

    protected function writePage(string $collection, array $page): bool
    {
        $title = null;
        $bodies = [];

        // Trip-level intent, which the leading note may override for itself.
        $publish = $page['publish'] ?? null;

        foreach ($page['sources'] as $index => $path) {
            $note = $this->note($path);

            if ($note === null) {
                continue;
            }

            // The note's own H1 titles the page; the rest is body text.
            if ($index === 0) {
                $title = $note['h1'];
                $publish = $note['publish'] ?? $publish;
            }

            $body = $this->demoteHeadings($note['body']);
            $body = $this->rewriteLinks($body, $path, $page['route']);
            $body = $this->dropEmptySections($body);
            $body = trim($body);

            if ($body !== '') {
                $bodies[] = $body;
            }
        }

        if ($bodies === [] && $title === null) {
            $this->warnings[] = "Nothing to write for {$collection}/{$page['slug']}, skipped.";

            return false;
        }

        if (($page['forceTitle'] ?? false) || $title === null || $title === '') {
            $title = $page['title'];
        }

        $body = implode("\n\n", $bodies);

        $matter = ['title' => $title, 'order' => $page['order']];

        if (isset($page['section'])) {
            $matter['section'] = $page['section'];
        }

        // A chapter is a landing page other pages hang off; the `trip` keys are
        // its counterpart, naming the chapter a sub-page belongs to.
        if (! empty($page['chapter'])) {
            $matter['chapter'] = true;
        }

        if (isset($page['trip'])) {
            $matter['trip'] = $page['trip'];
        }

        if (isset($page['tripTitle'])) {
            $matter['tripTitle'] = $page['tripTitle'];
        }

        // Publishing is opt-out, so a page shows unless its note asked to be
        // held back. A page whose source notes are still bare headings would
        // publish blank, so it stays back too, and says so on stdout.
        $hasProse = $this->hasProse($body);

        if (! $hasProse) {
            $this->warnings[] = "{$collection}/{$page['slug']}.md carries no text yet (source notes are headings only), held back.";
        }

        $matter['published'] = $publish !== false && $hasProse;

        $out = $this->frontMatter($matter)."\n".$body."\n";

        file_put_contents("{$this->content}/{$collection}/{$page['slug']}.md", $out);

        return true;
    }

    protected function stripBom(string $raw): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    }

    /** Drop any YAML front matter the source note carries of its own. */
    protected function stripFrontMatter(string $raw): string
    {
        if (preg_match('/\A---\R.*?\R---[ \t]*(\R|\z)/s', $raw, $m)) {
            return substr($raw, strlen($m[0]));
        }

        return $raw;
    }

    /**
     * The note's own `publish:` flag, read out of its YAML front matter before
     * that block is dropped. Publishing is opt-OUT: `null` means the note said
     * nothing, and the site treats it as published.
     */
    protected function publishFlag(string $raw): ?bool
    {
        if (! preg_match('/\A---\R(?<matter>.*?)\R---[ \t]*(\R|\z)/s', $raw, $m)) {
            return null;
        }

        if (! preg_match('/^publish[ \t]*:[ \t]*(?<value>\S+)/mi', $m['matter'], $flag)) {
            return null;
        }

        // Obsidian writes plain YAML scalars here, quoted or not.
        return match (mb_strtolower(trim($flag['value'], "\"' \t"))) {
            'false', 'no', 'off', '0' => false,
            default => true,
        };
    }

    /**
     * Pull the first `# H1` out of the body and return it alongside the
     * remaining text. Returns `[null, $body]` when the note has no H1.
     *
     * @return array{0: string|null, 1: string}
     */
    protected function extractH1(string $body): array
    {
        $lines = explode("\n", $body);
        $fenced = false;

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s{0,3}(```|~~~)/', $line)) {
                $fenced = ! $fenced;

                continue;
            }

            if ($fenced || ! preg_match('/^#[ \t]+(.*\S)\s*$/', $line, $m)) {
                continue;
            }

            unset($lines[$i]);

            return [trim($m[1]), implode("\n", $lines)];
        }

        return [null, $body];
    }

    /** Demote every remaining in-body `# H1` to `## H2`. */
    protected function demoteHeadings(string $body): string
    {
        $lines = explode("\n", $body);
        $fenced = false;

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s{0,3}(```|~~~)/', $line)) {
                $fenced = ! $fenced;

                continue;
            }

            if (! $fenced && preg_match('/^#[ \t]/', $line)) {
                $lines[$i] = '#'.$line;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Drop sub-headings that hold nothing, such as the `### Photos` placeholder
     * left in a note before the pictures are uploaded. Stop-level headings
     * (`##`) stay: they are the outline of the trip.
     */
    protected function dropEmptySections(string $body): string
    {
        $lines = explode("\n", $body);
        $fenced = false;
        $drop = [];

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s{0,3}(```|~~~)/', $line)) {
                $fenced = ! $fenced;

                continue;
            }

            if ($fenced || ! preg_match('/^#{3,6}[ \t]/', $line)) {
                continue;
            }

            if ($this->sectionIsEmpty($lines, $i)) {
                $drop[$i] = true;
            }
        }

        if ($drop === []) {
            return $body;
        }

        return implode("\n", array_values(array_diff_key($lines, $drop)));
    }

    /**
     * True when nothing but blank lines follows a heading, up to the next
     * heading or the end of the note.
     *
     * @param  array<int, string>  $lines
     */
    protected function sectionIsEmpty(array $lines, int $heading): bool
    {
        $count = count($lines);

        for ($i = $heading + 1; $i < $count; $i++) {
            if (preg_match('/^#{1,6}[ \t]/', $lines[$i])) {
                return true;
            }

            if (trim($lines[$i]) !== '') {
                return false;
            }
        }

        return true;
    }

    /** True when the body holds something other than headings and blank lines. */
    protected function hasProse(string $body): bool
    {
        foreach (explode("\n", $body) as $line) {
            if (trim($line) !== '' && ! preg_match('/^#{1,6}[ \t]/', $line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Point internal `.md` links at their site route, adding the heading
     * fragment when the target note was merged into a bigger page. Targets
     * that never made it into a collection lose the link and keep their text.
     * Image embeds pass through untouched.
     */
    protected function rewriteLinks(string $body, string $source, string $route): string
    {
        // The url group tolerates two levels of nested parentheses, enough for
        // the `(Bere Island).md` style names used in the vault.
        $pattern = '/(?<img>!?)\[(?<text>[^\]]*)\]\((?<url>(?:[^()]|\((?:[^()]|\([^()]*\))*\))*)\)/';

        return preg_replace_callback($pattern, function (array $m) use ($source) {
            if ($m['img'] === '!') {
                return $m[0];
            }

            $target = trim($m['url']);

            // Leave external links, anchors and mail links alone.
            if ($target === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//|#)~i', $target)) {
                return $m[0];
            }

            [$path, $anchor] = array_pad(explode('#', $target, 2), 2, null);

            if (! preg_match('/\.md$/i', rawurldecode($path))) {
                return $m[0];
            }

            $resolved = $this->resolveNote(rawurldecode($path), $source);

            if ($resolved === null) {
                return $m['text'];
            }

            // An explicit target heading wins over the merged-note fragment,
            // normalised the same way the renderer builds heading ids.
            $fragment = $anchor !== null
                ? $this->fragment(rawurldecode($anchor))
                : $resolved['fragment'];

            $href = $resolved['route'].($fragment !== null && $fragment !== '' ? "#{$fragment}" : '');

            return "[{$m['text']}]({$href})";
        }, $body) ?? $body;
    }

    /**
     * Map a link target onto a site destination, trying the path relative to
     * the note, then to the vault root, then a unique basename match.
     *
     * @return array{route: string, fragment: string|null}|null
     */
    protected function resolveNote(string $target, string $source): ?array
    {
        $candidates = [
            dirname($source).'/'.$target,
            $this->vault.'/'.ltrim($target, '/'),
        ];

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);

            if ($real !== false && isset($this->routes[$real])) {
                return $this->routes[$real];
            }
        }

        $match = $this->byBasename[mb_strtolower(basename($target))] ?? null;

        return is_string($match) ? ($this->routes[$match] ?? null) : null;
    }

    /**
     * Slug from a note or folder name: drop the `NN.` ordering prefix, split
     * CamelCase, then slugify.
     */
    protected function slug(string $name): string
    {
        return Str::slug($this->titleFromName($name));
    }

    /**
     * Keep a slug unique inside its collection: every page is a file named
     * after its slug, so a clash would overwrite an earlier page.
     */
    protected function uniqueSlug(string $collection, string $slug): string
    {
        $slug = $slug === '' ? 'untitled' : $slug;
        $candidate = $slug;
        $suffix = 2;

        while (isset($this->usedSlugs[$collection][$candidate])) {
            $candidate = $slug.'-'.$suffix++;
        }

        $this->usedSlugs[$collection][$candidate] = true;

        return $candidate;
    }

    /**
     * The `NN.` ordering prefix of a note or folder name, as an integer.
     * Names without one fall back to `$default`, sorting last.
     */
    protected function orderPrefix(string $name, int $default): int
    {
        return (int) (preg_match('/^\s*(\d+)\./', $name, $m) ? $m[1] : $default);
    }

    /**
     * Fragment matching the id the markdown renderer puts on that heading, so
     * a link to a merged note lands on its section.
     */
    protected function fragment(string $heading): string
    {
        // The renderer slugs the heading's plain text, links included.
        $heading = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $heading) ?? $heading;

        return $this->slugNormalizer->normalize($heading);
    }

    /** Fallback title for notes with no H1: the filename, prefix removed. */
    protected function titleFromName(string $name): string
    {
        $name = preg_replace('/^\s*\d+\.\s*/', '', $name) ?? $name;

        return trim(preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $name) ?? $name);
    }

    /**
     * Serialise front matter with ASCII double quotes only, so nothing typed
     * in the notes leaks a smart quote into a YAML key.
     */
    protected function frontMatter(array $matter): string
    {
        $lines = ['---'];

        foreach ($matter as $key => $value) {
            $lines[] = match (true) {
                is_bool($value) => "{$key}: ".($value ? 'true' : 'false'),
                is_int($value) => "{$key}: {$value}",
                default => "{$key}: \"{$this->yamlString((string) $value)}\"",
            };
        }

        $lines[] = '---';

        return implode("\n", $lines)."\n";
    }

    protected function yamlString(string $value): string
    {
        $value = strtr($value, [
            "\u{201C}" => '"', "\u{201D}" => '"', "\u{201E}" => '"', "\u{201F}" => '"',
            "\u{2018}" => "'", "\u{2019}" => "'",
        ]);

        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return str_replace(['\\', '"'], ['\\\\', '\\"'], trim($value));
    }

    protected function relative(string $path): string
    {
        return ltrim(str_replace($this->vault, '', $path), '/');
    }
}
