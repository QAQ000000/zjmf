<?php

namespace app\admin\command;

function time()
{
    return $GLOBALS['host_restrictions_clock'];
}

function active_log_final(...$arguments)
{
    $GLOBALS['host_restrictions_logs'][] = $arguments;
}
