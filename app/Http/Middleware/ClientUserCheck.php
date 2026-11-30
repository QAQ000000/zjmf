<?php

namespace App\Http\Middleware;

final class ClientUserCheck extends UserCheck
{
    use ValidatesClientContact;
}
