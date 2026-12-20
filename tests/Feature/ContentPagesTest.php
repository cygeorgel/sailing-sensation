<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The site's content is hand-written markdown under content/, so nothing
 * regenerates it if a page is renamed or a link goes stale. These tests catch
 * both: every page must render, and every internal link must land somewhere.
 */
class ContentPagesTest extends TestCase
{
    /** Collection folder under content/ => URL segment (see routes/web.php). */
    private const SECTIONS = [
        'plywood' => 'plywood-sailboats',
        'sailings' => 'sailings',
    ];

    public function test_the_home_page_and_every_section_index_render(): void
    {
        $this->get('/')->assertOk();

        foreach (self::SECTIONS as $segment) {
            $this->get("/{$segment}")->assertOk();
        }
    }

    public function test_every_published_page_renders(): void
    {
        $checked = 0;

        foreach (self::SECTIONS as $collection => $segment) {
            foreach ($this->pages($collection) as $slug => $file) {
                if ($this->isHeldBack($file)) {
                    continue;
                }

                $this->assertSame(200, $this->get("/{$segment}/{$slug}")->getStatusCode(),
                    "content/{$collection}/{$slug}.md does not render");
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked, 'no published page found under content/');
    }

    public function test_every_internal_link_resolves(): void
    {
        $links = [];

        foreach (glob(base_path('content/*/*.md')) ?: [] as $file) {
            if ($this->isHeldBack($file)) {
                continue;
            }

            preg_match_all('/\]\((\/[^)\s#]*)/', (string) file_get_contents($file), $m);

            foreach ($m[1] as $url) {
                $links[$url][] = str_replace(base_path().'/', '', $file);
            }
        }

        foreach ($links as $url => $from) {
            $status = $this->get($url)->getStatusCode();

            // /about is a redirect to the home page, where the About text lives.
            $this->assertContains($status, [200, 301, 302],
                "{$url} returns {$status}, linked from ".implode(', ', array_unique($from)));
        }
    }

    /** @return array<string, string> slug => file */
    private function pages(string $collection): array
    {
        $pages = [];

        foreach (glob(base_path("content/{$collection}/*.md")) ?: [] as $file) {
            $pages[basename($file, '.md')] = $file;
        }

        return $pages;
    }

    /** Same rule as MarkdownService::isPublished: only `published: false` hides. */
    private function isHeldBack(string $file): bool
    {
        $text = (string) file_get_contents($file);

        return (bool) preg_match('/\A---\R(?:(?!---\R).*\R)*?published:\s*false\s*\R/', $text);
    }
}
