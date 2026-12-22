<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Docs\DocsRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The MCP page documents a whole HTTP transport that readers copy into their
 * app, so what the page shows has to be the source, character for character.
 */
class McpTransportExampleTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function examples(): array
    {
        return [
            'TypeScript' => ['typescript', 'ts', '// mcp-http.ts'],
            'Python' => ['python', 'python', '# mcp_http.py'],
        ];
    }

    #[DataProvider('examples')]
    public function test_the_page_shows_the_example_exactly_as_written(string $tab, string $fence, string $firstLine): void
    {
        $source = str_replace("\r\n", "\n", (string) file_get_contents(resource_path('docs/packages/mcp.md')));
        $pattern = '/^```'.$fence.'\n('.preg_quote($firstLine, '/').'\n.*?)^```$/ms';
        $this->assertSame(1, preg_match_all($pattern, $source, $written));

        $html = app(DocsRepository::class)->page('packages/mcp')['html'];
        preg_match_all('/<div class="doc-language-code" data-doc-language="'.$tab.'">(.*?)<\/div>/s', $html, $blocks);

        $shown = array_values(array_filter(
            array_map(fn (string $block): string => html_entity_decode(strip_tags($block), ENT_QUOTES | ENT_HTML5), $blocks[1]),
            fn (string $code): bool => str_contains($code, $firstLine),
        ));

        $this->assertCount(1, $shown);
        $this->assertSame(trim($written[1][0]), trim($shown[0]));

        $markdown = (string) $this->get('/docs/packages/mcp.md')->assertOk()->getContent();
        $this->assertStringContainsString($written[1][0], str_replace("\r\n", "\n", $markdown));
    }

    public function test_every_heading_of_the_page_is_rendered_once(): void
    {
        $page = app(DocsRepository::class)->page('packages/mcp');
        $source = (string) preg_replace('/^```.*?^```/ms', '', str_replace("\r\n", "\n", (string) file_get_contents(resource_path('docs/packages/mcp.md'))));
        $written = preg_match_all('/^#{2,3} /m', $source);

        $this->assertGreaterThan(0, $written);
        $this->assertSame($written, preg_match_all('/<h[23] id="/', $page['html']));
        $this->assertStringContainsString('HTTP transport (TypeScript and Python)', $page['html']);
    }
}
