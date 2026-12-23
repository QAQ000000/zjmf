<?php

namespace App\Services\Settings;

/** Configuration presentation, input conversion, and post-update actions. */
final class SettingsOptions
{
    use \app\admin\common\server\ConfigGeneral;

    public const SEO_FIELDS = ['seo_title', 'seo_desc', 'seo_keywords'];

    public function searchGetParam($v, $ks)
    {
        $is_true = false;
        foreach ($this->replceArr as $key => $val) {
            $is_true = in_array($ks, $val);
            if ($is_true) {
                $k = $key;
                break;
            }
        }
        if (!$is_true) {
            return $v;
        }
        $action = "setup" . ucfirst($k);
        return method_exists($this, $action) ? $this->{$action}($v) : [];
    }

    public function changeParam($ks, $v)
    {
        $is_true = false;
        foreach ($this->changeArr as $key => $val) {
            $is_true = in_array($ks, $val);
            if ($is_true) {
                $k = $key;
                break;
            }
        }
        if (!$is_true) {
            return $v;
        }
        $action = "getup" . ucfirst($k);
        return method_exists($this, $action) ? $this->{$action}($ks, $v) : [];
    }

    public function configUpdateAfter($param)
    {
        foreach ($param as $key => $val) {
            $action = "updateAfter" . ucfirst($key);
            if (method_exists($this, $action)) {
                $this->{$action}();
            }
        }
        return true;
    }
}
