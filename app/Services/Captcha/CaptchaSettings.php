<?php

namespace App\Services\Captcha;

use App\Services\Captcha\Contracts\CaptchaDriver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use think\captcha\Captcha;

class CaptchaSettings
{
    private const SECRET_MASK = '********';

    public function __construct(private CaptchaDriverRegistry $registry, private CaptchaManager $manager)
    {
    }

    public function describe(): array
    {
        $drivers = $configs = [];
        foreach ($this->registry->all() as $key => $driver) {
            $fields = $driver->fields();
            $drivers[] = ['key' => $key] + $driver->meta() + ['fields' => $fields];
            $config = $this->driverConfig($driver);
            foreach ($fields as $field) {
                $name = $field['key'];
                $configs[$key][$name] = !empty($field['secret']) && $config[$name] !== ''
                    ? self::SECRET_MASK : $config[$name];
            }
            $configs[$key] ??= [];
        }

        return [
            'drivers' => $drivers,
            'active_driver' => $this->manager->driver()->key(),
            'trigger_mode' => $this->manager->triggerMode(),
            'threshold' => $this->manager->threshold(),
            'admin_fallback_image' => (int) (bool) configuration('captcha_admin_fallback_image'),
            'driver_configs' => $configs,
        ];
    }

    public function driverConfig(CaptchaDriver $driver): array
    {
        $key = $driver->key();
        $stored = $key === 'image'
            ? configuration(['captcha_length', 'captcha_combination'])
            : $this->readConfig('captcha_driver_config_' . $key);
        $config = [];
        foreach ($driver->fields() as $field) {
            $name = $field['key'];
            $value = $stored[$name] ?? $field['default'] ?? null;
            if (!empty($field['secret'])) {
                try {
                    $value = empty($stored[$name]) ? '' : Crypt::decryptString($stored[$name]);
                } catch (DecryptException) {
                    $value = '';
                }
            }
            $config[$name] = $value;
        }

        if ($key === 'image') {
            $config['captcha_configuration'] = $this->readConfig('captcha_configuration');
        }

        return $config;
    }

    private function readConfig(string $key): array
    {
        $data = json_decode((string) configuration($key), true);
        return is_array($data) ? $data : [];
    }

    public function changes(array $input): array
    {
        $input = Validator::make($input, [
            'active_driver' => ['sometimes', 'string', Rule::in(array_keys($this->registry->all()))],
            'trigger_mode' => ['sometimes', Rule::in(CaptchaManager::MODES)],
            'threshold' => ['sometimes', 'integer', 'between:1,30'],
            'admin_fallback_image' => ['sometimes', 'boolean'],
            'driver_config' => ['sometimes', 'array'],
            'captcha_configuration' => ['sometimes', 'nullable', 'array'],
            'is_captcha' => ['sometimes', 'boolean'],
            'login_error_switch' => ['sometimes', 'boolean'],
            'login_error_max_num' => ['sometimes', 'integer', 'between:1,30'],
            ...array_fill_keys(CaptchaManager::PURPOSES, ['sometimes', 'boolean']),
        ])->validate() + $input;

        $key = $input['active_driver'] ?? $this->manager->driver()->key();
        $driver = $this->registry->get($key);
        $updates = array_intersect_key($input, array_fill_keys(CaptchaManager::PURPOSES, true));
        $updates = array_map('intval', $updates);
        if (isset($input['active_driver'])) {
            $updates['captcha_active_driver'] = $key;
        }
        if (isset($input['admin_fallback_image'])) {
            $updates['captcha_admin_fallback_image'] = (int) $input['admin_fallback_image'];
        }
        $updates += $this->policyChanges($input);

        // Legacy image fields may be edited while another driver is active.
        $imageInput = array_intersect_key($input, array_flip(['captcha_length', 'captcha_combination']));
        if ($key === 'image') {
            $imageInput = ($input['driver_config'] ?? []) + $imageInput;
        }
        if ($imageInput !== [] || ($key === 'image' && isset($input['active_driver']))) {
            $updates += $this->validatedFields($this->registry->get('image'), $imageInput);
        }

        $drawing = $this->readConfig('captcha_configuration');
        $drawingChanged = array_key_exists('captcha_configuration', $input);
        $nested = $input['captcha_configuration'] ?? [];
        foreach ((new Captcha())->getConfig() as $name => $default) {
            $flat = cmf_parse_name($name, 0);
            $drawingChanged = $drawingChanged || array_key_exists($flat, $input);
            $drawing[$name] = $input[$flat] ?? $nested[$flat] ?? $nested[$name] ?? $drawing[$name] ?? $default;
        }
        if ($drawingChanged) {
            $updates['captcha_configuration'] = json_encode($drawing, JSON_THROW_ON_ERROR);
        }

        if ($key !== 'image' && (isset($input['active_driver']) || isset($input['driver_config']))) {
            $config = $this->validatedFields($driver, $input['driver_config'] ?? []);
            foreach ($driver->fields() as $field) {
                $name = $field['key'];
                if (!empty($field['secret']) && isset($config[$name]) && $config[$name] !== '') {
                    $config[$name] = Crypt::encryptString($config[$name]);
                }
            }
            $updates['captcha_driver_config_' . $key] = json_encode($config, JSON_THROW_ON_ERROR);
        }

        return $updates;
    }

    public function policyChanges(array $input): array
    {
        $updates = [];
        $mode = $input['trigger_mode'] ?? null;
        // The old form echoes the GET payload, including an unchanged mode.
        // Its edited master switch must still apply when saving that payload.
        $legacyMasterChanged = isset($input['is_captcha'])
            && (bool) $input['is_captcha'] !== (bool) configuration('is_captcha');
        if ($legacyMasterChanged && $mode === $this->manager->triggerMode()) {
            $mode = null;
        }
        if ($mode === null && (isset($input['login_error_switch']) || isset($input['is_captcha']))) {
            $mode = match (true) {
                isset($input['is_captcha']) && !$input['is_captcha'] && empty($input['login_error_switch']) => 'off',
                (bool) ($input['login_error_switch'] ?? configuration('login_error_switch')) => 'threshold',
                (bool) ($input['is_captcha'] ?? configuration('is_captcha')) => 'always',
                default => 'off',
            };
        }
        if ($mode !== null) {
            $updates['captcha_trigger_mode'] = $mode;
            $updates['login_error_switch'] = (int) ($mode === 'threshold');
            $updates['is_captcha'] = (int) ($mode !== 'off');
        }
        $threshold = $input['threshold'] ?? $input['login_error_max_num'] ?? null;
        if ($threshold !== null) {
            $updates['captcha_threshold'] = $updates['login_error_max_num'] = max(1, min(30, (int) $threshold));
        }

        return $updates;
    }

    private function validatedFields(CaptchaDriver $driver, array $input): array
    {
        $config = $this->driverConfig($driver);
        $rules = [];
        foreach ($driver->fields() as $field) {
            $key = $field['key'];
            $value = $input[$key] ?? null;
            $placeholder = !empty($field['secret']) && in_array($value, [null, '', self::SECRET_MASK], true);
            if (array_key_exists($key, $input) && !$placeholder) {
                $config[$key] = $value;
            }
            $rules[$key] = [!empty($field['required']) ? 'required' : 'nullable', ...((array) ($field['rules'] ?? []))];
        }

        $validator = Validator::make($config, $rules);
        if ($validator->fails()) {
            // Validation responses contain field names, never their submitted values.
            throw ValidationException::withMessages([
                'driver_config' => '验证码模块参数无效：' . implode('、', $validator->errors()->keys()),
            ]);
        }

        return $validator->validated();
    }
}
