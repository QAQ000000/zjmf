<?php

namespace app\admin\command;

function time()
{
    $time = $GLOBALS['ticket_auto_reply_times'] === [] ? $GLOBALS['ticket_auto_reply_clock'] : array_shift($GLOBALS['ticket_auto_reply_times']);
    $GLOBALS['ticket_auto_reply_events'][] = ['time', $time];

    return $time;
}

function active_log_final(...$arguments)
{
    $GLOBALS['ticket_auto_reply_logs'][] = $arguments;
    $GLOBALS['ticket_auto_reply_events'][] = ['log', $arguments];
    if ($GLOBALS['ticket_auto_reply_on_log'] !== null) {
        ($GLOBALS['ticket_auto_reply_on_log'])(...$arguments);
    }
}
