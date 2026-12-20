<?php

namespace App\Http\Controllers;

use App\Services\MarkdownService;
use Illuminate\Contracts\View\View;

class SiteController extends Controller
{
    /**
     * Sections of the public site, keyed by the collection folder under
     * content/. Route names share that key, so `plywood` owns
     * `plywood.index` / `plywood.show`.
     */
    private const SECTIONS = [
        'plywood' => [
            'label' => 'Plywood/Epoxy Sailboats & RM',
            'blurb' => 'Plywood and epoxy hulls, the RM boatyard, and the RM 1060 in particular.',
        ],
        'sailings' => [
            'label' => 'Sailings',
            'blurb' => 'Passage logs and pictures from the trips Sailing Sensation has made.',
        ],
    ];

    public function __construct(private readonly MarkdownService $markdown) {}

    public function home(): View
    {
        $cards = [];

        foreach (self::SECTIONS as $section => $meta) {
            $cards[] = [
                'label' => $meta['label'],
                'blurb' => $meta['blurb'],
                'url' => route("{$section}.index"),
            ];
        }

        return view('home', [
            'page' => $this->markdown->getPage('pages', 'about'),
            'sections' => $cards,
        ]);
    }

    public function index(string $section): View
    {
        $meta = $this->sectionMeta($section);

        $items = $this->markdown->getCollection($section);

        // Sailings is the only two-level section: the index lists trip
        // chapters, and each chapter page links to its own legs.
        if ($section === 'sailings') {
            $items = $items->filter(fn (array $item) => ! empty($item['chapter']))->values();
        }

        return view('collection.index', [
            'section' => $section,
            'sectionTitle' => $meta['label'],
            'sectionBlurb' => $meta['blurb'],
            'items' => $items,
        ]);
    }

    /**
     * Argument order matters: Laravel hands route parameters to controller
     * methods positionally, and values set with `defaults()` come after the
     * ones taken from the URI. `$slug` is in the URI, `$section` is a default.
     */
    public function show(string $slug, string $section): View
    {
        $meta = $this->sectionMeta($section);

        $page = $this->markdown->getPage($section, $slug);

        abort_if($page === null, 404);

        return view('collection.show', [
            'section' => $section,
            'sectionTitle' => $meta['label'],
            'slug' => $slug,
            'page' => $page,
        ]);
    }

    /**
     * @return array{label: string, blurb: string}
     */
    private function sectionMeta(string $section): array
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);

        return self::SECTIONS[$section];
    }
}
