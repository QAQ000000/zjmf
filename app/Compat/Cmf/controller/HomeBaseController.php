<?php

namespace cmf\controller;

class HomeBaseController extends \think\Controller
{
    public $lang = '';

    protected function initialize()
    {
        $this->lang = home_system_lang();
        parent::initialize();
    }
}
