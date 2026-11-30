<?php

namespace App\Http\Middleware;

final class ClientCheck extends Check
{
    use ValidatesClientContact;
}
