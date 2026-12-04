<?php

namespace App\Services\Settings;

use App\Support\ThinkDbBridge;
use Closure;
use app\admin\validate\ConfigGeneralValidate;
use think\Request;

/** Request-local dependencies shared by independently grouped settings use cases. */
final class SettingsContext
{
    public readonly SettingsOptions $options;

    public function __construct(
        public readonly Request $request,
        public readonly mixed $language,
        public readonly ConfigGeneralValidate $validation,
        public readonly array $allowedSettings,
        private readonly Closure $access,
    ) {
        $this->options = new SettingsOptions();
    }

    public function canAccess(int $adminId, string $action): bool
    {
        // Keep the original controller's permission identity and role checks.
        return ($this->access)($adminId, $action);
    }

    public function save(array $values): void
    {
        ThinkDbBridge::transaction(function () use ($values): void {
            foreach ($values as $setting => $value) {
                // updateConfiguration also maintains the existing cache contract.
                updateConfiguration($setting, $value);
            }
        });
    }
}
