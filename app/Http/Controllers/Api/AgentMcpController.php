<?php

namespace App\Http\Controllers\Api;

use App\Http\Middleware\AuthenticateAgent;
use App\Services\AgentIntegration\Business\AgentTools;
use App\Services\AgentIntegration\Business\ToolFailure;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ServerCapabilities;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\RequestContext;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\PassthroughMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class AgentMcpController
{
    public function __invoke(Request $request, AgentTools $tools): Response
    {
        $credential = $request->attributes->get(AuthenticateAgent::CREDENTIAL);
        $ip = $request->ip();
        $requestId = (string) Str::uuid();
        $executed = false;
        $registered = [];
        $definitions = AgentTools::definitions();
        $builder = Server::builder()->setServerInfo('zjmf', '1.0.0', title: 'ZJMF Agent')
            ->setCapabilities(new ServerCapabilities(resources: false, prompts: false));

        foreach ($definitions as $name => $definition) {
            if (!$tools->allowed($credential, $name)) {
                continue;
            }
            $registered[$name] = true;
            $readOnly = $name !== 'add_ticket_note';
            $builder->addTool(
                function (RequestContext $context) use ($tools, $credential, $name, $ip, $requestId, &$executed): CallToolResult {
                    $executed = true;
                    /** @var CallToolRequest $call */
                    $call = $context->getRequest();

                    return $this->call($tools, $credential, $name, $call->arguments, $ip, $requestId);
                },
                name: $name,
                description: $definition['description'],
                annotations: new ToolAnnotations(readOnlyHint: $readOnly, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                inputSchema: $definition['schema'],
            );
        }

        $factory = new HttpFactory;
        $psr = (new PsrHttpFactory($factory, $factory, $factory, $factory))->createRequest($request)
            ->withoutHeader('Authorization')->withoutHeader('Cookie');
        // Laravel verifies the configured origin and authenticates every request before dispatch.
        $transport = new StreamableHttpTransport($psr, $factory, $factory,
            middleware: [new PassthroughMiddleware], maxBodyBytes: AuthenticateAgent::MAX_BODY);
        $response = (new HttpFoundationFactory)->createResponse($builder->build()->run($transport));

        if (!$executed && $request->isMethod('POST') && $request->json('method') === 'tools/call') {
            $name = $request->json('params.name');
            if (is_string($name) && isset($definitions[$name])) {
                $this->audit($credential, $name, (array) $request->json('params.arguments', []), $ip,
                    $requestId, isset($registered[$name]) ? 'invalid_request' : 'forbidden');
            }
        }
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }

    private function call(AgentTools $tools, object $credential, string $name, array $arguments, string $ip, string $requestId): CallToolResult
    {
        try {
            $result = $tools->execute($credential, $name, $arguments, $ip, $requestId);
            if ($name !== 'add_ticket_note') {
                $this->audit($credential, $name, $arguments, $ip, $requestId, 'success');
            }

            return $this->result($result + ['request_id' => $requestId]);
        } catch (ValidationException) {
            $code = 'invalid_request';
        } catch (ToolFailure $failure) {
            $code = $failure->errorCode;
        } catch (Throwable $error) {
            Log::error('Agent tool execution failed', ['request_id' => $requestId, 'type' => $error::class]);
            $code = 'server_error';
        }

        $this->audit($credential, $name, $arguments, $ip, $requestId, $code);

        return $this->result(['error' => $code, 'request_id' => $requestId], true);
    }

    private function result(array $data, bool $error = false): CallToolResult
    {
        $content = new TextContent(json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE));

        return new CallToolResult([$content], isError: $error, structuredContent: json_decode($content->text, flags: JSON_THROW_ON_ERROR));
    }

    private function audit(object $credential, string $name, array $arguments, string $ip, string $requestId, string $outcome): void
    {
        $key = match ($name) {
            'list_clients' => 'client_id',
            'list_invoices' => 'invoice_id',
            'list_hosts' => 'host_id',
            default => 'ticket_id',
        };
        $resourceId = $arguments[$key] ?? null;
        DB::table('agent_audit')->insert([
            'credential_id' => $credential->id,
            'admin_id' => $credential->admin_id,
            'tool' => $name,
            'resource_id' => is_int($resourceId) && $resourceId > 0 ? $resourceId : null,
            'ip' => $ip,
            'outcome' => $outcome,
            'request_id' => $requestId,
            'created_at' => time(),
        ]);
    }
}
