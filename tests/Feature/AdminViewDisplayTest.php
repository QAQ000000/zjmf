<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ViewBusinessController;
use App\Http\Controllers\Admin\ViewClientsController;
use App\Http\Controllers\Admin\ViewFinanceController;
use App\Http\Controllers\Admin\ViewGoodController;
use App\Http\Controllers\Admin\ViewResourceController;
use App\Http\Controllers\Admin\ViewStatisticsController;
use App\Http\Controllers\Admin\ViewSystemController;
use App\Http\Controllers\Admin\ViewWorkorderController;
use Illuminate\Http\JsonResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminViewDisplayTest extends TestCase
{
    public static function controllers(): iterable
    {
        foreach ([ViewBusinessController::class, ViewGoodController::class, ViewResourceController::class,
            ViewSystemController::class, ViewStatisticsController::class, ViewFinanceController::class,
            ViewWorkorderController::class, ViewClientsController::class] as $class) {
            yield $class => [$class];
        }
    }

    #[DataProvider('controllers')]
    public function test_display_only_passes_array_data_and_preserves_the_client_path_field(string $class): void
    {
        $cases = [
            [['REDIRECT_URL' => 'input', 'flag' => false], ['REDIRECT_URL' => 'input', 'flag' => false]],
            [new JsonResponse(['nested' => ['a' => 0]]), ['nested' => ['a' => 0]]],
            [new JsonResponse(42), []],
            [new Response('{"count":2}'), ['count' => 2]],
            [new Response('"text"'), []],
            [new Response('{'), []],
            [null, []],
        ];
        $controller = $this->createPartialMock($class, ['view']);
        $controller->expects($this->exactly(count($cases) * 2))->method('view')
            ->willReturnCallback(static fn ($template, $data) => [$template, $data]);
        $server = $_SERVER;
        try {
            foreach (['/admin/clients/edit' => 'clients', '' => ''] as $url => $template) {
                if ($url === '') {
                    unset($_SERVER['REDIRECT_URL']);
                } else {
                    $_SERVER['REDIRECT_URL'] = $url;
                }
                foreach ($cases as [$input, $expected]) {
                    if ($class === ViewClientsController::class) {
                        $expected['REDIRECT_URL'] = $template;
                    }
                    $this->assertSame([$template, $expected], $controller->display($input));
                }
            }
        } finally {
            $_SERVER = $server;
        }
    }
}
