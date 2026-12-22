<?php

namespace App\Admin\Command;

function asyncCurlMulti($batch)
{
    return app('test.checkout.cron.transport')($batch);
}
