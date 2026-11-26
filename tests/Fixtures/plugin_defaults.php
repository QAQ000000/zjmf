<?php

namespace Tests\Fixtures\PluginDefaults {
    final class Calls
    {
        public static array $templates = [];
        public static array $uninstalls = [];

        public static function reset(): void
        {
            self::$templates = [];
            self::$uninstalls = [];
        }
    }
}

namespace gateways\codexdefaultsgateway {
    final class CodexdefaultsgatewayPlugin
    {
        public function uninstall(): bool
        {
            \Tests\Fixtures\PluginDefaults\Calls::$uninstalls[] = 'gateways';
            return true;
        }
    }
}

namespace sms\codexdefaultssms {
    final class CodexdefaultssmsPlugin
    {
        public function deleteCnTemplate(array $payload): array
        {
            \Tests\Fixtures\PluginDefaults\Calls::$templates[] = ['cn', $payload];
            return ['status' => 200];
        }

        public function deleteGlobalTemplate(array $payload): array
        {
            \Tests\Fixtures\PluginDefaults\Calls::$templates[] = ['global', $payload];
            return ['status' => 200];
        }

        public function uninstall(): bool
        {
            \Tests\Fixtures\PluginDefaults\Calls::$uninstalls[] = 'sms';
            return true;
        }
    }
}

namespace mail\codexdefaultsmail {
    final class CodexdefaultsmailPlugin
    {
        public function uninstall(): bool
        {
            \Tests\Fixtures\PluginDefaults\Calls::$uninstalls[] = 'mail';
            return true;
        }
    }
}
