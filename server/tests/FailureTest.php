<?php

use Fleetbase\ExtendedServiceRates\Orders\Failure;

test('a failure is written to the PHP error log when the log channel is unavailable', function () {
    $file     = tempnam(sys_get_temp_dir(), 'esr');
    $previous = ini_set('error_log', $file);

    try {
        Failure::log(new RuntimeException('boom'), 'order-1');
    } finally {
        ini_set('error_log', $previous === false ? '' : $previous);
    }

    $written = (string) file_get_contents($file);
    unlink($file);

    expect($written)->toContain('order-1')->toContain('boom');
});
