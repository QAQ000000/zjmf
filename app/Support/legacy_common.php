<?php

defined("CMF_ROOT") || define("CMF_ROOT", dirname(__DIR__, 2) . "/");
defined("CMF_DATA") || define("CMF_DATA", CMF_ROOT . "data/");
defined("DOWN_PATH") || define("DOWN_PATH", CMF_ROOT . "downloads/");
defined("DOWN_PATH1") || define("DOWN_PATH1", CMF_ROOT . "public/downloads/");
defined("TICKET_DOWN_PATH") || define("TICKET_DOWN_PATH", DOWN_PATH . "ticket/");
defined("SUPPORT_DOWN_PATH") || define("SUPPORT_DOWN_PATH", DOWN_PATH1 . "support/");
defined("DATABASE_DOWN_PATH") || define("DATABASE_DOWN_PATH", DOWN_PATH . "database/");
defined("UPLOAD_PATH") || define("UPLOAD_PATH", CMF_ROOT . "uploads/");
defined("UPLOAD_DEFAULT") || define("UPLOAD_DEFAULT", UPLOAD_PATH . "common/default/");
defined("APP_PATH") || define("APP_PATH", CMF_ROOT . "app/");
defined("WEB_ROOT") || define("WEB_ROOT", dirname(__DIR__, 2) . "/public/");
defined("DESC") || define("DESC", "DESC");
defined("ASC") || define("ASC", "ASC");

// Ordinary legacy functions were available before either extension executed.
// Load declarations first; these files perform no work at file scope.
require_once __DIR__ . '/LegacyFunctions/Common/TextArrays.php';
require_once __DIR__ . '/LegacyFunctions/Common/Authentication.php';
require_once __DIR__ . '/LegacyFunctions/Common/SecondVerification.php';
require_once __DIR__ . '/LegacyFunctions/Common/Cryptography.php';
require_once __DIR__ . '/LegacyFunctions/Common/Licensing.php';
require_once __DIR__ . '/LegacyFunctions/Common/Locale.php';
require_once __DIR__ . '/LegacyFunctions/Common/Themes.php';
require_once __DIR__ . '/LegacyFunctions/Common/Configuration.php';
require_once __DIR__ . '/LegacyFunctions/Common/HttpRequests.php';
require_once __DIR__ . '/LegacyFunctions/Common/AsyncRequests.php';
require_once __DIR__ . '/LegacyFunctions/Common/Files.php';
require_once __DIR__ . '/LegacyFunctions/Common/Currencies.php';
require_once __DIR__ . '/LegacyFunctions/Common/BillingCycles.php';
require_once __DIR__ . '/LegacyFunctions/Common/ActivityLogs.php';
require_once __DIR__ . '/LegacyFunctions/Common/Billing.php';
require_once __DIR__ . '/LegacyFunctions/Common/Gateways.php';
require_once __DIR__ . '/LegacyFunctions/Common/Notifications.php';
require_once __DIR__ . '/LegacyFunctions/Common/AccountingLogs.php';
require_once __DIR__ . '/LegacyFunctions/Common/Marketing.php';
require_once __DIR__ . '/LegacyFunctions/Common/Affiliate.php';
require_once __DIR__ . '/LegacyFunctions/Common/Clients.php';
require_once __DIR__ . '/LegacyFunctions/Common/Certification.php';
require_once __DIR__ . '/LegacyFunctions/Common/ProductCatalog.php';
require_once __DIR__ . '/LegacyFunctions/Common/ProductOptions.php';
require_once __DIR__ . '/LegacyFunctions/Common/ProductPricing.php';
require_once __DIR__ . '/LegacyFunctions/Common/HostCredentials.php';
require_once __DIR__ . '/LegacyFunctions/Common/HostLifecycle.php';
require_once __DIR__ . '/LegacyFunctions/Common/Dcim.php';
require_once __DIR__ . '/LegacyFunctions/Common/Network.php';
require_once __DIR__ . '/LegacyFunctions/Common/Tickets.php';
require_once __DIR__ . '/LegacyFunctions/Common/Plugins.php';
require_once __DIR__ . '/LegacyFunctions/Common/Navigation.php';
require_once __DIR__ . '/LegacyFunctions/Common/UpgradeData.php';
require_once __DIR__ . '/LegacyFunctions/Common/UpgradeTemplates.php';
require_once __DIR__ . '/LegacyFunctions/Common/UpgradeLifecycle.php';
require_once __DIR__ . '/LegacyFunctions/Common/Responses.php';

require_once __DIR__ . "/legacy_zjmf.php";
if (file_exists(CMF_ROOT . "app/res/common.php")) {
	require_once "res/common.php";
}

// Extensions may provide these optional helpers before the legacy fallbacks.
if (!function_exists("now")) {
function now()
{
	return date("Y-m-d H:i:s");
}
}

if (!function_exists("json")) {
function json($data = [], $code = 200, $header = [], $options = [])
{
	if (defined("VIEW_TEMPLATE_RETURN_ARRAY") && VIEW_TEMPLATE_RETURN_ARRAY === true) {
		return $data;
	}
	return \think\Response::create($data, "json", $code, $header, $options);
}
}
