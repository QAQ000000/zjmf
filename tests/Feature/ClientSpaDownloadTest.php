<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientSpaDownloadTest extends TestCase
{
    use ProductEditDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin',
            'downloads', 'downloadcats', 'host', 'product_downloads']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'spa-download-fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Mine', 'status' => 1],
            ['id' => 8, 'username' => 'Other', 'status' => 1],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'profile']);
        DB::table('downloadcats')->insert(['id' => 1, 'name' => 'Public', 'hidden' => 0]);
        DB::table('downloads')->insert(['id' => 11, 'category' => 1, 'title' => 'Document', 'location' => 'document.txt',
            'locationname' => 'document.txt', 'filetype' => 'local']);
        $this->directory = sys_get_temp_dir().'/zjmf-spa-download-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/files', 0700, true);
        file_put_contents($this->directory.'/files/document.txt', 'Synthetic download fixture');
        config(['client.download_root' => $this->directory.'/files']);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem)->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_public_files_are_downloadable_and_counted_without_credentials(): void
    {
        $this->get('/v1/client/public/downloads/11/file')->assertOk()->assertDownload('document.txt');
        $this->assertDatabaseHas('downloads', ['id' => 11, 'downloads' => 1]);
    }

    public function test_hidden_file_or_category_is_not_exposed_or_counted(): void
    {
        DB::table('downloads')->where('id', 11)->update(['hidden' => 1]);
        $this->getJson('/v1/client/public/downloads/11/file')->assertNotFound();
        DB::table('downloads')->where('id', 11)->update(['hidden' => 0]);
        DB::table('downloadcats')->where('id', 1)->update(['hidden' => 1]);
        $this->getJson('/v1/client/public/downloads/11/file')->assertNotFound();
        $this->assertDatabaseHas('downloads', ['id' => 11, 'downloads' => 0]);
    }

    public function test_clients_only_download_requires_a_valid_bearer_instead_of_input_uid(): void
    {
        DB::table('downloads')->where('id', 11)->update(['clientsonly' => 1]);
        $this->getJson('/v1/client/public/downloads/11/file?uid=7')->assertUnauthorized();
        $this->withToken(createJwt(['id' => 7, 'username' => 'Mine']))
            ->get('/v1/client/public/downloads/11/file')->assertOk()->assertDownload();
    }

    public function test_product_download_requires_an_active_owned_host_and_contact_product_permission(): void
    {
        DB::table('downloads')->where('id', 11)->update(['productdownload' => 1]);
        DB::table('product_downloads')->insert(['product_id' => 5, 'download_id' => 11]);
        DB::table('host')->insert(['id' => 91, 'uid' => 8, 'productid' => 5, 'domainstatus' => 'Active']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Mine']))
            ->getJson('/v1/client/public/downloads/11/file?uid=8')->assertForbidden();
        DB::table('host')->where('id', 91)->update(['uid' => 7, 'domainstatus' => 'Suspended']);
        $this->getJson('/v1/client/public/downloads/11/file')->assertForbidden();
        DB::table('host')->where('id', 91)->update(['domainstatus' => 'Active']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 41]))
            ->getJson('/v1/client/public/downloads/11/file')->assertForbidden();
        DB::table('contacts')->where('id', 41)->update(['permissions' => 'products']);
        $this->get('/v1/client/public/downloads/11/file')->assertOk()->assertDownload();
        $this->assertDatabaseHas('downloads', ['id' => 11, 'downloads' => 1]);
    }

    public function test_parent_path_and_symlink_escape_are_rejected_without_counter_updates(): void
    {
        file_put_contents($this->directory.'/private.txt', 'Outside the download root');
        DB::table('downloads')->where('id', 11)->update(['location' => '../private.txt']);
        $this->getJson('/v1/client/public/downloads/11/file')->assertNotFound();
        symlink($this->directory.'/private.txt', $this->directory.'/files/link.txt');
        DB::table('downloads')->where('id', 11)->update(['location' => 'link.txt']);
        $this->getJson('/v1/client/public/downloads/11/file')->assertNotFound();
        $this->assertDatabaseHas('downloads', ['id' => 11, 'downloads' => 0]);
    }

    public function test_content_disposition_removes_crlf_and_path_components(): void
    {
        DB::table('downloads')->where('id', 11)->update(['locationname' => "../报告\r\nX-Injected: true.txt"]);
        $response = $this->get('/v1/client/public/downloads/11/file')->assertOk();
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertStringNotContainsString('../', $disposition);
        $this->assertFalse($response->headers->has('X-Injected'));
    }

    public function test_remote_download_is_a_safe_redirect_envelope_and_never_fetches_the_url(): void
    {
        DB::table('downloads')->where('id', 11)->update(['filetype' => 'remote', 'locationname' => 'https://files.example.invalid/archive.zip']);
        $this->getJson('/v1/client/public/downloads/11/file')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.redirect', 'https://files.example.invalid/archive.zip');
        foreach (['javascript:alert(1)', 'file:///etc/passwd', 'data:text/html,bad'] as $url) {
            DB::table('downloads')->where('id', 11)->update(['locationname' => $url]);
            $this->getJson('/v1/client/public/downloads/11/file')->assertNotFound();
        }
        $this->assertDatabaseHas('downloads', ['id' => 11, 'downloads' => 1]);
    }
}
