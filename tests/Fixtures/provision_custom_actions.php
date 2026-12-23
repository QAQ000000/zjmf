<?php

function nokvm_AllowFunction() { return ['client' => ['CreateSnap']]; }
function nokvm_CreateSnap($params) { return ['status' => 'success', 'msg' => 'snapshot '.$params['hostid']]; }
function bthosts_AllowFunction() { return ['client' => ['Sync'], 'admin' => ['Resource']]; }
function bthosts_Sync($params) { return 'ok'; }
function bthosts_Resource($params) { return 'success'; }
function certificatefixture_AllowFunction() { return ['client' => ['Download', 'Sync', 'terminateaccount'], 'admin' => 'Download']; }
function certificatefixture_TerminateAccount($params) { throw new LogicException('Standard action called'); }
function certificatefixture_Sync($params) { throw new LogicException('Standard action called'); }
function certificatefixture_Download($params, $request) { return ['status' => 'success', 'msg' => $request['key']]; }
