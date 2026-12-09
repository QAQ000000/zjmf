<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

final class Passkeys
{
    public function __construct(private LoginChallenges $challenges, private LoginAccounts $accounts) {}

    public function options(string $scope, ?array $account = null): array
    {
        app(AlternativeLoginFlow::class)->enabled($scope, 'passkey');
        [$host, $origin] = $this->site();
        if ($account) {
            $existing = DB::table('login_passkeys')->where('account_type', $scope)->where('account_id', $account['id'])->get();
            $exclude = $existing->map(fn ($row) => new PublicKeyCredentialDescriptor('public-key',
                $this->record($row->credential)->publicKeyCredentialId))->all();
            $name = $account[$scope === 'admin' ? 'user_login' : 'email'] ?: (string) $account['id'];
            $options = new PublicKeyCredentialCreationOptions(
                new PublicKeyCredentialRpEntity('', $host),
                new PublicKeyCredentialUserEntity($scope.':'.$name, $this->handle($scope, (int) $account['id']), $scope.':'.$name),
                random_bytes(32), [new PublicKeyCredentialParameters('public-key', -7), new PublicKeyCredentialParameters('public-key', -257)],
                new AuthenticatorSelectionCriteria(userVerification: 'required', residentKey: 'required'),
                'none', $exclude, 60000,
            );
        } else {
            app(AlternativeLoginFlow::class)->check($scope, 'passkey');
            $options = new PublicKeyCredentialRequestOptions(random_bytes(32), $host, userVerification: 'required', timeout: 60000);
        }
        $json = $this->serializer()->serialize($options, 'json');
        $token = $this->challenges->issue($scope.($account ? ':register' : ':assert'), [
            'options' => $options, 'origin' => $origin, 'id' => $account['id'] ?? 0,
            'fingerprint' => $account ? $this->accounts->fingerprint($scope, $account) : '',
        ]);

        return ['challenge' => $token, 'publicKey' => json_decode($json, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function register(string $scope, array $account, string $token, array $payload, string $name): void
    {
        app(AlternativeLoginFlow::class)->enabled($scope, 'passkey');
        $this->challenges->consume($scope.':register', $token, function ($challenge) use ($scope, $account, $payload, $name) {
            if ((int) $challenge['id'] !== (int) $account['id']
                || ! hash_equals($challenge['fingerprint'], $this->accounts->fingerprint($scope, $account))) {
                $this->challenges->invalid();
            }
            [$host, $factory] = $this->factory($challenge['origin']);
            $credential = $this->credential($payload);
            if (! $credential->response instanceof AuthenticatorAttestationResponse) {
                $this->challenges->invalid();
            }
            $options = $challenge['options'];
            $record = (new AuthenticatorAttestationResponseValidator($factory->creationCeremony()))
                ->check($credential->response, $options, $host);
            DB::table('login_passkeys')->insert([
                'account_type' => $scope, 'account_id' => $account['id'], 'name' => $name,
                'credential_hash' => hash('sha256', $record->publicKeyCredentialId),
                'credential' => $this->serializer()->serialize($record, 'json'),
                'created_at' => time(), 'last_used_at' => 0,
            ]);
        });
    }

    public function authenticate(string $scope, string $token, array $payload): array
    {
        $flow = app(AlternativeLoginFlow::class);
        $flow->enabled($scope, 'passkey');
        $flow->check($scope, 'passkey');
        try {
            return $this->challenges->consume($scope.':assert', $token, function ($challenge) use ($scope, $payload, $flow) {
                [$host, $factory] = $this->factory($challenge['origin']);
                $credential = $this->credential($payload);
                if (! $credential->response instanceof AuthenticatorAssertionResponse) {
                    $this->challenges->invalid();
                }

                return DB::transaction(function () use ($scope, $credential, $challenge, $host, $factory, $flow) {
                    $row = DB::table('login_passkeys')->where('account_type', $scope)
                        ->where('credential_hash', hash('sha256', $credential->rawId))->lockForUpdate()->first();
                    if (! $row) {
                        $this->challenges->invalid();
                    }
                    $account = $this->accounts->find($scope, (int) $row->account_id);
                    $options = $challenge['options'];
                    $record = $this->record($row->credential);
                    if (! hash_equals($this->handle($scope, (int) $row->account_id), $record->userHandle)) {
                        $this->challenges->invalid();
                    }
                    $record = (new AuthenticatorAssertionResponseValidator($factory->requestCeremony()))
                        ->check($record, $credential->response, $options, $host, $credential->response->userHandle);
                    DB::table('login_passkeys')->where('id', $row->id)->update([
                        'credential' => $this->serializer()->serialize($record, 'json'), 'last_used_at' => time(),
                    ]);

                    return $flow->authenticated($scope, $account, 'passkey', (int) $row->id);
                });
            });
        } catch (\Throwable $error) {
            $flow->failed($scope, 'passkey');
            throw $error;
        }
    }

    private function handle(string $scope, int $id): string
    {
        return hash('sha256', $scope.':'.$id, true);
    }

    private function credential(array $payload): PublicKeyCredential
    {
        return $this->serializer()->deserialize(json_encode($payload, JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
    }

    private function record(string $json): CredentialRecord
    {
        return $this->serializer()->deserialize($json, CredentialRecord::class, 'json');
    }

    private function serializer(): SerializerInterface
    {
        return (new WebauthnSerializerFactory(new AttestationStatementSupportManager([new NoneAttestationStatementSupport])))->create();
    }

    private function factory(string $expectedOrigin): array
    {
        [$host, $origin] = $this->site();
        if (! hash_equals($origin, $expectedOrigin)) {
            $this->challenges->invalid();
        }
        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins([$origin]);

        return [$host, $factory];
    }

    private function site(): array
    {
        $url = rtrim((string) (configuration('web_url') ?: config('app.url')), '/');
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $scheme = strtolower($parts['scheme'] ?? '');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            throw ValidationException::withMessages(['passkey' => 'Passkey 请使用 HTTPS 域名或 localhost，不能使用 IP 地址']);
        }
        if ($host === '' || ! in_array($scheme, ['https', 'http'], true) || isset($parts['user']) || isset($parts['pass'])
            || ($scheme !== 'https' && ! in_array($host, ['localhost'], true))) {
            throw ValidationException::withMessages(['passkey' => 'Passkey 需要 HTTPS 或 localhost 站点']);
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return [$host, $scheme.'://'.$host.(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80) ? '' : ':'.$port)];
    }
}
