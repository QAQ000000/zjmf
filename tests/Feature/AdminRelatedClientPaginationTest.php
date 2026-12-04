<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminRelatedClientPaginationTest extends TestCase
{
    use ProductEditDatabase;

    public function test_related_client_route_uses_page_and_limit_independently(): void
    {
        $this->createProductEditTables(['configuration', 'user', 'clients', 'auth_rule', 'user_token']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        foreach ([45, 11, 30, 20] as $id) {
            DB::table('clients')->insert(['id' => $id, 'username' => 'Client '.$id]);
        }
        config(['page' => 1, 'limit' => 3]);
        $this->withoutExceptionHandling();
        $this->withSession(['ADMIN_ID' => 1]);

        $this->assertPage('?page=1&limit=2', [11, 20]);
        $this->assertPage('?page=2&limit=2', [30, 45]);
        $this->assertPage('?page=2', [45]);
        $this->assertPage('?limit=1', [11]);
        $this->assertPage('', [11, 20, 30]);
        $this->assertPage('?page=0&limit=2', [11, 20]);
        $this->assertPage('?page=2&limit=-1', [45]);
        $this->assertPage('?page[]=2&limit=1.5', [11, 20, 30]);
        $this->assertPage('?page='.PHP_INT_MAX.'&limit=3', []);
    }

    private function assertPage(string $query, array $ids): void
    {
        $response = $this->getJson('/admin/relation_user_list'.$query)->assertOk()->assertJsonCount(count($ids));
        $this->assertSame($ids, array_column($response->json(), 'id'));
    }
}
