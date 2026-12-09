<?php
// Helper for tests/run.php: runs one request through the real Router with stub handlers.
// Usage: php tests/router_case.php METHOD /path
require __DIR__ . '/../core/Response.php';
require __DIR__ . '/../core/Router.php';

$router = new Router();
$router->add('GET',  '/events/{id}',              fn(int $id)    => Response::ok(['id' => $id, 'type' => gettype($id)]));
$router->add('PUT',  '/events/{id}',              fn(int $id)    => Response::ok('put'));
$router->add('GET',  '/customers/{nic}/events',   fn(string $nic) => Response::ok(['nic' => $nic]));
$router->add('GET',  '/events/{id}/participants', fn(int $id)    => Response::ok('participants'));

$router->dispatch($argv[1], $argv[2]);
