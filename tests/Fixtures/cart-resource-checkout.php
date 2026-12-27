<?php

require_once __DIR__.'/host-resource-driver.php';

function resourceHostCreate(int $hostId): never
{
    throw new LogicException('Pricing a resource must not provision a host');
}
