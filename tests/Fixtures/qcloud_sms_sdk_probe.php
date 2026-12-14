<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use TencentCloud\Common\AbstractClient;
use TencentCloud\Common\Credential;
use TencentCloud\Common\Http\HttpConnection;
use TencentCloud\Common\Profile\ClientProfile;
use TencentCloud\Common\Profile\HttpProfile;
use TencentCloud\Sms\V20190711\SmsClient as LegacySmsClient;
use TencentCloud\Sms\V20210111\Models\SendSmsRequest;
use TencentCloud\Sms\V20210111\SmsClient;

$root = dirname(__DIR__, 2);
$pluginRoot = $root.'/public/plugins/sms/qcloudsms';
if ($argv[1] === 'plugin') {
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $plugin = (new ReflectionClass(sms\qcloudsms\QcloudsmsPlugin::class))->newInstanceWithoutConstructor();
    $name = $plugin->info['name'];
} else {
    require $pluginRoot.'/vendor/autoload.php';
    $name = null;
}

$profile = new ClientProfile();
$http = new HttpProfile();
$http->setKeepAlive(true);
$profile->setHttpProfile($http);
$sdk = new SmsClient(new Credential('fixture-id', 'fixture-key'), 'ap-guangzhou', $profile);

// Replace the SDK connection's transport before invoking any action. It cannot send real SMS.
$history = [];
$handler = HandlerStack::create(new MockHandler([new Response(200, [], json_encode([
    'Response' => ['RequestId' => 'fixture', 'SendStatusSet' => [['Code' => 'Ok']]],
], JSON_THROW_ON_ERROR))]));
$handler->push(Middleware::history($history));
$connection = (new ReflectionProperty(AbstractClient::class, 'httpConn'))->getValue($sdk);
(new ReflectionProperty(HttpConnection::class, 'client'))->setValue($connection, new Client([
    'handler' => $handler, 'base_uri' => 'https://sms.example.test',
]));
$request = new SendSmsRequest();
$request->fromJsonString('{"PhoneNumberSet":["+12025550100"],"SmsSdkAppId":"fixture-app","SignName":"fixture-sign","TemplateId":"123","TemplateParamSet":["42"]}');
$result = $sdk->SendSms($request);
$sent = $history[0]['request'];
echo json_encode([
    'plugin' => $name,
    'guzzle' => substr((new ReflectionClass(Client::class))->getFileName(), strlen($root) + 1),
    'legacy_sdk' => class_exists(LegacySmsClient::class),
    'action' => $sent->getHeaderLine('X-TC-Action'),
    'template' => json_decode((string) $sent->getBody(), true, flags: JSON_THROW_ON_ERROR)['TemplateParamSet'],
    'request_id' => $result->RequestId,
], JSON_THROW_ON_ERROR);
