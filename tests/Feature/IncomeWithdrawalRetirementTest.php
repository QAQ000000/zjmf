<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AffiliateController;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IncomeWithdrawalRetirementTest extends TestCase
{
    public static function routeModes(): array
    {
        return ['registered' => [false], 'cached' => [true]];
    }

    #[DataProvider('routeModes')]
    public function test_income_withdrawal_is_removed_and_affiliate_withdrawal_keeps_its_admin_boundary(bool $cached): void
    {
        $router = $this->app['router'];
        if ($cached) {
            $router->setCompiledRoutes($router->getRoutes()->compile());
        }

        $prefix = '/'.trim(config('zjmf.admin_prefix', 'admin'), '/');
        foreach ([[], ['ADMIN_ID' => 1]] as $session) {
            $this->withSession($session);
            foreach (['GET', 'HEAD', 'POST'] as $method) {
                $this->json($method, $prefix.'/withdraw/withdraw', [
                    'id' => 17, 'status' => 'Active', 'admin_id' => 1,
                ])->assertNotFound();
            }
        }

        foreach ([
            'aff/affiwithdraw_record' => 'affiwithdrawrecord',
            'aff/affiwithdrawsh' => 'affiwithdrawsh',
        ] as $path => $action) {
            $route = $router->getRoutes()->match(Request::create($prefix.'/'.$path, 'POST'));
            $this->assertSame(AffiliateController::class.'@'.$action, $route->getActionName());
            $this->assertContains('admin.check', $route->gatherMiddleware());
            $this->assertSame(['POST'], $route->methods());
        }
    }
}
