<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('mail.default') !== 'log' || ! $app->environment('local') || config('database.default') !== 'pgsql' || config('database.connections.pgsql.url') || config('database.connections.pgsql.host') !== '127.0.0.1' || (int) config('database.connections.pgsql.port') !== 5433 || config('database.connections.pgsql.database') !== 'villora' || config('database.connections.pgsql.username') !== 'villora') {
    exit(1);
}
$ok = DB::selectOne("select current_database()='villora' and current_user='villora' and inet_server_port()=5433 and host(inet_server_addr())='127.0.0.1' and to_regclass('reservations') is not null and to_regclass('concierge_chunks') is not null and to_regclass('tasks') is not null as ok")->ok;
exit($ok ? 0 : 1);
