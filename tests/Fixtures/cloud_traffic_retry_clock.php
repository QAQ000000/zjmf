<?php

namespace app\admin\command;

function time()
{
    return \strtotime('2026-12-01 12:00:00');
}

function date($format, $timestamp = null)
{
    return \date($format, $timestamp ?? time());
}
