<?php

namespace Tests\Feature;

use ErrorException;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class LegacyPhpWarningTest extends TestCase
{
    public function test_new_controller_warnings_reach_laravel_even_for_the_same_missing_key(): void
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Undefined array key "username"');

        $handler = $this->warningHandler();
        $handler(E_WARNING, 'Undefined array key "username"', app_path('Http/Controllers/Admin/UpstreamExpiryMonitorController.php'), 1);
    }

    public function test_confirmed_legacy_warnings_are_logged_once_per_site(): void
    {
        $file = app_path('Support/legacy_zjmf.php');
        $message = 'Undefined array key "username"';
        Log::spy();

        $handler = $this->warningHandler();
        $this->assertTrue($handler(E_WARNING, $message, $file, 1));
        $this->assertTrue($handler(E_WARNING, $message, $file, 1));
        Log::shouldHaveReceived('warning')->once()->with('Legacy PHP compatibility warning', [
            'message' => $message, 'file' => $file, 'line' => 1,
        ]);
    }

    public function test_unexpected_legacy_field_warnings_reach_laravel(): void
    {
        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Undefined array key "unexpected"');

        $handler = $this->warningHandler();
        $handler(E_WARNING, 'Undefined array key "unexpected"', app_path('Support/legacy_zjmf.php'), 1);
    }

    private function warningHandler(): callable
    {
        $handler = set_error_handler(static fn () => false);
        restore_error_handler();

        return $handler;
    }
}
