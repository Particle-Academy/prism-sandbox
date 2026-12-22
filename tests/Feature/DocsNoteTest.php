<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Docs\DocsRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A note belongs to one page of one exact release, and the release's own page is never edited. */
class DocsNoteTest extends TestCase
{
    private const PAGE = 'core-concepts/human-in-the-loop';

    private const LABEL = 'Added after this version was released';

    private function onVersion(string $version): DocsRepository
    {
        $docs = new class($version) extends DocsRepository
        {
            public function __construct(private string $installed) {}

            public function version(): string
            {
                return $this->installed;
            }
        };
        $this->app->instance(DocsRepository::class, $docs);

        return $docs;
    }

    private function source(): string
    {
        return trim((string) file_get_contents(resource_path('docs/notes/v0.156.2/'.self::PAGE.'.md')));
    }

    public function test_the_page_and_its_markdown_show_the_note_first(): void
    {
        $this->onVersion('v0.156.2');

        $note = $this->get('/docs/'.self::PAGE)->assertOk()->viewData('page')['props']['page']['note'];
        $this->assertStringContainsString(self::LABEL, $note);
        $this->assertSame(substr_count($this->source(), '```php'), substr_count($note, '<pre'));

        preg_match_all('/^```php\n(.*?)^```$/ms', $this->source(), $written);
        preg_match_all('/<pre.*?<\/pre>/s', $note, $shown);
        $this->assertSame(
            array_map(trim(...), $written[1]),
            array_map(fn (string $code): string => trim(html_entity_decode(strip_tags($code), ENT_QUOTES | ENT_HTML5)), $shown[0]),
        );

        $markdown = (string) $this->get('/docs/'.self::PAGE.'.md')->assertOk()->getContent();
        $this->assertLessThan(strpos($markdown, '# Human-in-the-Loop'), strpos($markdown, self::LABEL));
        $this->assertStringContainsString($this->source(), $markdown);
    }

    /** @return array<string, array{string}> */
    public static function otherVersions(): array
    {
        return ['next' => ['v0.156.3'], 'previous' => ['v0.156.1'], 'longer' => ['v0.156.20'], 'development' => ['dev-main'], 'unknown' => ['dev']];
    }

    #[DataProvider('otherVersions')]
    public function test_another_version_has_no_note_even_after_the_page_was_cached(string $version): void
    {
        $this->assertNotSame('', $this->onVersion('v0.156.2')->page(self::PAGE)['note']);

        $docs = $this->onVersion($version);
        $this->assertSame('', $docs->page(self::PAGE)['note']);
        $this->assertStringNotContainsString(self::LABEL, (string) $docs->markdown(self::PAGE));
    }

    public function test_a_page_cached_before_the_note_changed_is_not_served_again(): void
    {
        $file = resource_path('docs/notes/v0.156.2/'.self::PAGE.'.md');
        $before = (string) file_get_contents($file);
        $this->onVersion('v0.156.2')->page(self::PAGE);

        try {
            file_put_contents($file, $before."\nOne more line.\n");
            clearstatcache();
            $this->assertStringContainsString('One more line.', $this->onVersion('v0.156.2')->page(self::PAGE)['note']);
        } finally {
            file_put_contents($file, $before);
        }
    }

    public function test_no_other_page_has_a_note(): void
    {
        $docs = $this->onVersion('v0.156.2');

        foreach ($docs->pages() as $item) {
            $path = ltrim($item['link'], '/');
            if ($path !== self::PAGE) {
                $this->assertSame('', $docs->page($path)['note'], $path);
                $this->assertStringNotContainsString(self::LABEL, (string) $docs->markdown($path), $path);
            }
        }

        $this->get('/docs/notes/v0.156.2/'.self::PAGE)->assertNotFound();
        $this->get('/docs/notes/v0.156.2/'.self::PAGE.'.md')->assertNotFound();
    }

    public function test_the_release_page_is_the_same_with_and_without_the_note(): void
    {
        $with = $this->onVersion('v0.156.2');
        $without = $this->onVersion('v0.156.3');

        $this->assertSame(array_diff_key($without->page(self::PAGE), ['note' => 1]), array_diff_key($with->page(self::PAGE), ['note' => 1]));
        $this->assertStringEndsWith((string) $without->markdown(self::PAGE), (string) $with->markdown(self::PAGE));
        $this->assertSame($without->description(self::PAGE), $with->description(self::PAGE));
        $this->assertSame($without->searchIndex(), $with->searchIndex());
    }
}
