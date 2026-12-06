<?php

namespace app\admin\command;

function time()
{
    return $GLOBALS['cloud_traffic_config_clock'];
}
function date($format, $timestamp = null)
{
    return \date($format, $timestamp ?? time());
}
