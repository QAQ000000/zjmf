<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class CertificationSubmission
{
    public const ALREADY_SUBMITTED = 'Certification has already been submitted';
    public const PAYMENT_PENDING = 'Complete the pending certification payment first';
    public const UNRESOLVED_ATTEMPT = 'Unable to confirm the previous certification payment';

    public function submit(
        int $clientId,
        int $type,
        string $method,
        array $materials,
        string $pictures,
        array $customFields,
    ): array {
        return DB::transaction(function () use ($clientId, $type, $method, $materials, $pictures, $customFields): array {
            $client = DB::table('clients')->where('id', $clientId)->lockForUpdate()->first(['defaultgateway']);
            if ($client === null) {
                return ['status' => 400, 'msg' => lang('ERROR MESSAGE')];
            }

            $table = $type === 1 ? 'certifi_person' : 'certifi_company';
            $record = DB::table($table)->where('auth_user_id', $clientId)->lockForUpdate()->first();
            if ($type === 1) {
                $company = DB::table('certifi_company')->where('auth_user_id', $clientId)->lockForUpdate()->first(['status']);
                if ($company !== null && (int) $company->status !== 2) {
                    return ['status' => 400, 'msg' => lang('CERTIFI_COMPANY_COMPLETE')];
                }
            }
            if (in_array((int) ($record->status ?? 0), [1, 3], true)) {
                return ['status' => 400, 'msg' => self::ALREADY_SUBMITTED];
            }

            if ((int) ($record->status ?? 0) === 4) {
                $latest = $this->latestAttempt($clientId, $type);
                if ($latest !== null) {
                    $invoice = $this->invoiceForAttempt($latest);
                    if ($invoice !== null && in_array($invoice->status, InvoiceBalance::PAYABLE_STATUSES, true)) {
                        return $latest->certifi_type === $method
                            ? $this->success((int) $invoice->id)
                            : ['status' => 400, 'msg' => self::PAYMENT_PENDING];
                    }
                    if ($invoice?->status === 'Paid' || ($invoice === null && $this->isFreeAttempt($latest))) {
                        return $latest->certifi_type === $method
                            ? $this->success()
                            : ['status' => 400, 'msg' => self::ALREADY_SUBMITTED];
                    }
                }

                return ['status' => 400, 'msg' => self::UNRESOLVED_ATTEMPT];
            }

            $now = time();
            $status = $method === 'artificial' || (int) $materials['auth_card_type'] === 0 ? 3 : 4;
            $materials += ['certify_id' => '', 'auth_fail' => ''];
            $materials['status'] = $status;
            if ($record !== null) {
                DB::table($table)->where('id', $record->id)->update($materials + ['update_time' => $now]);
            } else {
                DB::table($table)->insert($materials + ['create_time' => $now]);
            }

            $invoiceId = $status === 4 ? $this->createFeeInvoice($clientId, $type, $method, $client->defaultgateway, $now) : null;
            DB::table('certifi_log')->insert([
                'uid' => $clientId, 'certifi_name' => $materials['auth_real_name'], 'card_type' => $materials['auth_card_type'],
                'idcard' => $materials['auth_card_number'], 'company_name' => $materials['company_name'] ?? '',
                'bank' => $materials['bank'], 'phone' => $materials['phone'],
                'company_organ_code' => $materials['company_organ_code'] ?? '', 'pic' => $pictures, 'create_time' => $now,
                'status' => $status, 'type' => $type, 'certifi_type' => $method,
                'custom_fields_log' => json_encode($customFields, JSON_THROW_ON_ERROR), 'invoice_id' => $invoiceId ?? 0,
            ]);
            if ($type !== 1 || (int) $materials['auth_card_type'] === 0) {
                DB::afterCommit(function () use ($clientId, $type, $materials): void {
                    try {
                        $key = $type === 1 ? 'Certification_home_personCertifiPost' : 'Certification_home_companyCertifiPost';
                        $subject = $type === 1 ? $materials['auth_real_name'] : $materials['company_name'];
                        active_logs(sprintf(home_system_lang()[$key], $subject), $clientId);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            }

            return $this->success($invoiceId);
        }, attempts: 3);
    }

    public function latestAttempt(int $clientId, int $type): ?object
    {
        // Direct company applications and personal-to-company upgrades share one record.
        return DB::table('certifi_log')->where('uid', $clientId)->whereIn('type', $type === 1 ? [1] : [2, 3])
            ->latest('id')->first();
    }

    public function isFreeAttempt(object $attempt): bool
    {
        if ($attempt->invoice_id !== null) {
            return (int) $attempt->invoice_id === 0;
        }

        // Legacy submissions did not record zero for a free attempt.
        return $this->feeAmount((int) $attempt->uid, $attempt->certifi_type, (int) $attempt->id) === null;
    }

    public function invoiceForAttempt(object $attempt): ?object
    {
        if ($attempt->certifi_type === 'artificial' || (int) $attempt->card_type !== 1) {
            return null;
        }
        $type = (int) $attempt->type === 1 ? 'certifi_person' : 'certifi_company';
        $invoice = DB::table('invoices')->where('uid', $attempt->uid)->where('type', $type)->where('delete_time', 0);
        if (($attempt->invoice_id ?? null) !== null) {
            return $attempt->invoice_id ? $invoice->where('id', $attempt->invoice_id)->first(['id', 'status', 'subtotal']) : null;
        }
        if (($attempt->create_time ?? null) === null) {
            return null;
        }

        // Old submissions lack an explicit link. Match the recorded provider and attempt time.
        return $invoice->where('url', $this->paymentUrl((int) $attempt->type, $attempt->certifi_type))
            ->where('create_time', '>=', $attempt->create_time)->latest('id')->first(['id', 'status', 'subtotal']);
    }

    public function isAwaitingPayment(object $attempt, ?object $invoice): bool
    {
        if ($invoice !== null) {
            return $invoice->status !== 'Paid';
        }

        return (int) ($attempt->invoice_id ?? 0) > 0;
    }

    private function feeAmount(int $clientId, string $method, ?int $beforeAttempt = null): ?string
    {
        $config = DB::table('plugin')->where('module', 'certification')->where('status', 1)->where('name', $method)->value('config');
        $config = json_decode((string) $config, true, flags: JSON_THROW_ON_ERROR);
        $configuredAmount = $config['amount'] ?? '0';
        if (!is_array($config) || !is_numeric($configuredAmount) || !is_finite((float) $configuredAmount)) {
            throw new RuntimeException('Invalid certification pricing');
        }
        $amount = number_format((float) $configuredAmount, 2, '.', '');
        if (bccomp($amount, '0', 2) <= 0) {
            return null;
        }

        $free = (int) ($config['free'] ?? 0);
        $attempts = DB::table('certifi_log')->where('uid', $clientId)->where('card_type', 1)->where('certifi_type', $method);
        if ($beforeAttempt !== null) {
            $attempts->where('id', '<', $beforeAttempt);
        }

        return $free < 0 || $attempts->count() < $free ? null : $amount;
    }

    private function createFeeInvoice(int $clientId, int $type, string $method, ?string $gateway, int $now): ?int
    {
        $amount = $this->feeAmount($clientId, $method);
        if ($amount === null) {
            return null;
        }

        $invoiceType = $type === 1 ? 'certifi_person' : 'certifi_company';
        $description = $type === 1 ? '个人认证' : '企业认证';
        $invoiceId = DB::table('invoices')->insertGetId([
            'uid' => $clientId, 'type' => $invoiceType, 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'create_time' => $now, 'due_time' => $now, 'paid_time' => 0, 'last_capture_attempt' => 0,
            'subtotal' => $amount, 'credit' => 0, 'tax' => 0, 'tax2' => 0, 'total' => $amount, 'taxrate' => 0, 'taxrate2' => 0,
            'payment' => $gateway ?? '', 'notes' => '', 'url' => $this->paymentUrl($type, $method),
        ]);
        DB::table('invoice_items')->insert([
            'invoice_id' => $invoiceId, 'uid' => $clientId, 'rel_id' => $clientId, 'type' => $invoiceType,
            'description' => $description, 'description2' => $description, 'amount' => $amount,
            'due_time' => $now, 'payment' => $gateway ?? '',
        ]);

        return $invoiceId;
    }

    private function paymentUrl(int $type, string $method): string
    {
        $action = $type === 1 ? 'personal' : 'enterprises';

        return "verified?action={$action}&step=authstart&type={$method}";
    }

    private function success(?int $invoiceId = null): array
    {
        return ['status' => 200, 'msg' => lang('SUCCESS MESSAGE'), 'data' => $invoiceId ? ['invoice_id' => $invoiceId] : []];
    }
}
