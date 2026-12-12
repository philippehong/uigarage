<?php

/**
 * AgentSkillTest
 *
 * Spec 011, US3: the "UI Garage design research" agent skill. Pro gets
 * the zip, free members get 403, guests sign in, and the tool names the
 * skill teaches match the tools the MCP server registers.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()                  - preview flags on (mcp flag)
 * 2. Download                 - Pro zip, free 403, guest login, flag off
 * 3. Skill text               - front matter, tool names match the server
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Mcp;

use App\Http\Controllers\Mcp\SkillDownloadController;
use App\Mcp\Servers\UiGarageServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Pennant\Feature;
use ReflectionClass;
use Tests\TestCase;
use ZipArchive;

class AgentSkillTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        config(['uigarage.preview_flags' => true]);
        Feature::flushCache();
    }

    // ──────────────────────────────────────────────
    // 2. Download
    // ──────────────────────────────────────────────
    public function test_pro_gets_the_skill_as_a_zip_with_this_server_address(): void
    {
        $response = $this->actingAs(User::factory()->editor()->create())->get('/mcp-setup/skill');

        $response->assertOk();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('uigarage-design-research.zip', (string) $response->headers->get('Content-Disposition'));

        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $this->assertSame([
            'uigarage-design-research/INSTALL.md',
            'uigarage-design-research/SKILL.md',
            'uigarage-design-research/reference.md',
        ], $names);
        $reference = (string) $zip->getFromName('uigarage-design-research/reference.md');
        $zip->close();

        $this->assertStringContainsString(url('/mcp'), $reference);
        $this->assertStringNotContainsString('{{APP_URL}}', $reference);
    }

    public function test_free_members_get_403_and_guests_sign_in(): void
    {
        $this->actingAs(User::factory()->create())->get('/mcp-setup/skill')->assertForbidden();
        auth()->logout();
        $this->get('/mcp-setup/skill')->assertRedirect('/login');
    }

    public function test_the_skill_is_404_when_mcp_is_off(): void
    {
        config(['uigarage.preview_flags' => false]);
        Feature::flushCache();

        $this->actingAs(User::factory()->create())->get('/mcp-setup/skill')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. Skill text
    // ──────────────────────────────────────────────
    // A renamed tool would leave every installed skill calling a tool that
    // no longer exists, so the build fails first.
    public function test_the_skill_names_exactly_the_tools_the_server_registers(): void
    {
        $files = SkillDownloadController::files();
        $registered = collect((new ReflectionClass(UiGarageServer::class))->getProperty('tools')->getDefaultValue())
            ->map(fn (string $tool) => (new ReflectionClass($tool))->getAttributes(Name::class)[0]->newInstance()->value)
            ->sort()
            ->values()
            ->all();

        preg_match_all('/^## (\w+)$/m', $files['reference.md'], $documented);
        $this->assertSame($registered, collect($documented[1])->sort()->values()->all());

        foreach ($registered as $tool) {
            $this->assertStringContainsString("`{$tool}`", $files['SKILL.md']);
        }
        $this->assertStringStartsWith("---\nname: uigarage-design-research\ndescription: ", $files['SKILL.md']);
    }
}
