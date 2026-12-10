<?php

namespace App\Services\AgentIntegration;

use Symfony\Component\HttpFoundation\IpUtils;

final class InstallationProfiles
{
    public const PATH = '/api/agent-mcp/v1';

    public function origin(): ?string
    {
        $override = trim((string) config('zjmf.agent_origin'));
        if ($override !== '') {
            return self::validOrigin($override);
        }

        $domain = trim((string) configuration('domain'));

        return self::validOrigin($domain !== '' ? $domain : (string) config('app.url'));
    }

    public function prompts(?string $origin): array
    {
        if ($origin === null) {
            return array_fill_keys(['codex', 'claude_code', 'dsh'], '');
        }
        $url = $origin.self::PATH;
        $quotedUrl = json_encode($url, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $claude = json_encode(['mcpServers' => ['zjmf' => [
            'type' => 'http', 'url' => $url, 'headers' => ['Authorization' => 'Bearer ${ZJMF_AGENT_TOKEN}'],
        ]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $dsh = <<<'TEXT'
            请将以下内容保存为本地 DeepSeek Harness 的 zjmf.patch.yml，然后使用 dsh web --patch ./zjmf.patch.yml 启动。由我在启动环境中设置 ZJMF_AGENT_TOKEN，或在 DSH 凭据管理中设置同名凭据。请勿读取、记录或输出 Token 的值，启动后检查 zjmf 的 MCP 工具是否可用。

            - insert:
                - id: mcp-zjmf
                  name: '@deepseek-ai/dsh-mcp-client'
                  inject: [credentials]
                  config:
                    serverName: zjmf
                    transport: streamable-http
                    url: ZJMF_AGENT_URL
                    expandTemplates: true
                    headers:
                      Authorization: 'Bearer ${credential:ZJMF_AGENT_TOKEN}'
            TEXT;

        return [
            'codex' => <<<TEXT
                请在本地 Codex 的 ~/.codex/config.toml 中合并以下配置。由我向启动 Codex 的环境提供 ZJMF_AGENT_TOKEN，请勿读取、记录或输出其值。配置后检查 zjmf MCP 是否已连接及工具列表是否可用。

                [mcp_servers.zjmf]
                url = $quotedUrl
                bearer_token_env_var = "ZJMF_AGENT_TOKEN"
                TEXT,
            'claude_code' => <<<TEXT
                请将以下内容合并到本地 Claude Code 工作目录的 .mcp.json。由我向启动 Claude Code 的环境提供 ZJMF_AGENT_TOKEN，请勿读取、记录或输出其值。启动后由我批准项目 MCP，并在 /mcp 中检查 zjmf 是否连接。

                $claude
                TEXT,
            'dsh' => str_replace('ZJMF_AGENT_URL', $quotedUrl, $dsh),
        ];
    }

    private static function validOrigin(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment', 'path'])) !== [] || $host === '') {
            return null;
        }
        $private = $host === 'localhost' || IpUtils::checkIp(trim($host, '[]'), [
            '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1', 'fc00::/7',
        ]);
        if ($scheme !== 'https' && ($scheme !== 'http' || !$private)) {
            return null;
        }
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = isset($parts['port']) && $parts['port'] !== $defaultPort ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }
}
