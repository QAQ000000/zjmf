<?php

namespace app\admin\command {
    use Tests\Support\CronCandidateEffects;

    function time()
    {
        return $GLOBALS['cron_closure_clock'];
    }
    function date($format, $timestamp = null)
    {
        return \date($format, $timestamp ?? $GLOBALS['cron_closure_clock']);
    }
    function strtotime($value, $base = null)
    {
        return \strtotime($value, $base ?? $GLOBALS['cron_closure_clock']);
    }
    function checkCertify($id)
    {
        CronCandidateEffects::hit('certification_checks', $id);
        if (CronCandidateEffects::$onCertify) {
            (CronCandidateEffects::$onCertify)($id);
        }

return $GLOBALS['cron_closure_certified'] ?? true;
    }
    function active_log_final(...$args)
    {
        CronCandidateEffects::hit('logs');
    }
    function check_type_is_use(...$args)
    {
        CronCandidateEffects::hit('sms_eligibility', $args[1]);

        return false;
    }
    function pushHostInfo(...$args)
    {
        CronCandidateEffects::hit('host_pushes');
    }
    function report($error)
    {
        throw $error;
    }
    function request()
    {
        return app('cron.candidate.request');
    }
    function configuration($key)
    {
        return '';
    }
    function de_authorize($value)
    {
        return ['domain' => CronCandidateEffects::$authorized ? 'synthetic.invalid' : ''];
    }
    function asyncCurlMulti($rows)
    {
        $c = CronCandidateEffects::class;
        $c::$asyncRows += count($rows);
        $c::$maxAsyncBatch = max($c::$maxAsyncBatch, count($rows));
        if (! $c::$countOnlyAsync) {
            $c::$async[] = $rows;
        }
        if ($c::$onAsync) {
            ($c::$onAsync)($rows);
        }

        return ['status' => 200];
    }
    function resourceCurl(...$args)
    {
        throw new \LogicException('Namespaced resource helper must not be used');
    }
}

namespace {
    use Tests\Support\CronCandidateEffects;

    function resourceCurl(...$args)
    {
        return CronCandidateEffects::resource(...$args);
    }
}

namespace App\Services\Cron {
    function fwrite($stream, $data)
    {
        $mode = $GLOBALS['f4_snapshot_write_mode'] ?? 'normal';
        if ($mode === 'fail') {
            return false;
        }

        return \fwrite($stream, $mode === 'partial' ? substr($data, 0, 7) : $data);
    }
}
