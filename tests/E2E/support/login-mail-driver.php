<?php

namespace mail\e2eauth;

final class E2eauthPlugin
{
    public function send(array $data): array
    {
        $root = (string) getenv('ZJMF_E2E_ROOT');
        if (!str_starts_with($root, '/tmp/zjmf-e2e-')) {
            throw new \RuntimeException('Mail fixture requires isolated E2E');
        }
        file_put_contents($root.'/auth-mail.jsonl', json_encode([
            'to' => $data['email'], 'subject' => $data['subject'], 'body' => $data['content'],
        ])."\n", FILE_APPEND | LOCK_EX);
        return ['status' => 'success'];
    }
}
