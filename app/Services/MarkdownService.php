<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;
use Spatie\YamlFrontMatter\YamlFrontMatter;

class MarkdownService
{
    protected MarkdownConverter $converter;

    protected string $contentPath;

    public function __construct()
    {
        $this->contentPath = base_path('content');

        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            // Headings carry an id so a link can target a section inside a
            // page. No visible permalink marker is rendered.
            'heading_permalink' => [
                'insert' => 'none',
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'min_heading_level' => 2,
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);

        $this->converter = new MarkdownConverter($environment);
    }

    /**
     * Load a single markdown page by collection + slug. An unpublished page
     * reads as absent, so callers 404 on it.
     *
     * @return array{meta: array, content: string}|null
     */
    public function getPage(string $collection, string $slug): ?array
    {
        $path = "{$this->contentPath}/{$collection}/{$slug}.md";

        if (! file_exists($path)) {
            return null;
        }

        $cacheKey = "md.{$collection}.{$slug}";
        $ttl = $this->ttl();

        $page = $ttl === 0
            ? $this->parse($path)
            : Cache::remember($cacheKey, $ttl, fn () => $this->parse($path));

        return $this->isPublished($page['meta']) ? $page : null;
    }

    /**
     * List all items in a collection.
     *
     * Unpublished pages are left out. Items carrying an `order` field sort
     * ascending; otherwise the newest `date` comes first. Every item is merged
     * with its `slug` and an `excerpt` fallback derived from the rendered
     * content.
     */
    public function getCollection(string $collection): Collection
    {
        $dir = "{$this->contentPath}/{$collection}";

        if (! is_dir($dir)) {
            return collect();
        }

        $cacheKey = "md.col.{$collection}";
        $ttl = $this->ttl();

        $loader = function () use ($dir) {
            $files = glob("{$dir}/*.md") ?: [];

            $items = collect($files)
                ->map(function (string $path) {
                    $filename = basename($path, '.md');
                    $parsed = $this->parse($path);
                    $meta = $parsed['meta'];

                    return array_merge($meta, [
                        'slug' => $filename,
                        'excerpt' => $meta['excerpt']
                            ?? Str::limit(strip_tags($parsed['content']), 220),
                    ]);
                })
                ->filter(fn (array $item) => $this->isPublished($item));

            $hasOrder = $items->contains(fn ($item) => isset($item['order']));

            return $hasOrder
                ? $items->sortBy(fn ($item) => $item['order'] ?? 999)->values()
                : $items->sortByDesc(fn ($item) => $item['date'] ?? '')->values();
        };

        return $ttl === 0 ? $loader() : Cache::remember($cacheKey, $ttl, $loader);
    }

    /**
     * Publishing is opt-out: only an explicit `published: false` holds a page
     * back, so hand-written content without the field keeps showing.
     *
     * @param  array<string, mixed>  $meta
     */
    private function isPublished(array $meta): bool
    {
        return ($meta['published'] ?? true) !== false;
    }

    /**
     * Cache lifetime in seconds — disabled outside production so content
     * edits show up immediately in development.
     */
    private function ttl(): int
    {
        return app()->isProduction() ? 3600 : 0;
    }

    /**
     * @return array{meta: array, content: string}
     */
    private function parse(string $path): array
    {
        $raw = file_get_contents($path);
        $parsed = YamlFrontMatter::parse($raw);

        return [
            'meta' => $parsed->matter(),
            'content' => (string) $this->converter->convert($parsed->body()),
        ];
    }
}
