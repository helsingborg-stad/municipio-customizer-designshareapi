<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ThemeApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function testHealthzReturnsNoContent()
    {
        $this->get('/healthz')->assertStatus(204);
    }

    public function testIndexReturnsEmptyListWhenNoThemesExist()
    {
        $this->get('/')->assertStatus(200)->assertExactJson([]);
    }

    public function testSingleReturns404ForUnknownTheme()
    {
        $this->get('/id/doesnotexist')
            ->assertStatus(404)
            ->assertJson(['code' => 404]);
    }

    public function testUpdateRejectsInvalidClientSiteId()
    {
        $this->post('/', ['name' => 'x'], ['CLIENT-SITE-ID' => 'too-short'])
            ->assertStatus(400)
            ->assertJson(['code' => 400]);
    }

    public function testUpdateStoresThemeThatCanBeFetched()
    {
        $response = $this->post('/', [
            'website'   => 'http://localhost',
            'name'      => 'Test theme',
            'dbVersion' => '1',
            'mods'      => ['color' => 'red'],
            'css'       => 'body{}',
        ], ['CLIENT-SITE-ID' => str_repeat('a', 32)]);

        $response->assertStatus(200)->assertJson([
            'code' => 200,
            'data' => ['name' => 'Test theme', 'public' => false],
        ]);

        $id = $response->json('data.id');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $id);
        Storage::disk('local')->assertExists("themes/{$id}.json");

        $this->get("/id/{$id}")
            ->assertStatus(200)
            ->assertJson([
                'id'      => $id,
                'name'    => 'Test theme',
                'mods'    => ['color' => 'red'],
                'isStale' => false,
            ]);

        // Non-public themes are not listed.
        $this->get('/')->assertStatus(200)->assertExactJson([]);
    }

    public function testIndexListsPublicThemesSortedAndSkipsStaleOnes()
    {
        $now = date('Y-m-d H:i:s');
        $old = date('Y-m-d H:i:s', strtotime('-2 months'));

        Storage::disk('local')->put('themes/b.json', json_encode(['id' => 'b', 'name' => 'Beta', 'website' => 'https://b.example.com', 'public' => true, 'updated' => $now]));
        Storage::disk('local')->put('themes/a.json', json_encode(['id' => 'a', 'name' => 'Alpha', 'website' => 'https://a.example.com', 'public' => true, 'updated' => $now]));
        Storage::disk('local')->put('themes/c.json', json_encode(['id' => 'c', 'name' => 'Stale', 'website' => 'https://c.example.com', 'public' => true, 'updated' => $old]));

        $this->get('/')->assertStatus(200)->assertExactJson([
            ['id' => 'a', 'name' => 'Alpha (a.example.com)'],
            ['id' => 'b', 'name' => 'Beta (b.example.com)'],
        ]);

        $this->get('/id/c')->assertStatus(200)->assertJson(['isStale' => true]);
    }
}
