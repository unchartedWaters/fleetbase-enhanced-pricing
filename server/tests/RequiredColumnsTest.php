<?php

use Fleetbase\ExtendedServiceRates\Orders\RequiredColumns;

// The column list check_install.sh reads: well formed, and every table is one the raw queries name.

test('the required columns are well formed', function () {
    expect(RequiredColumns::TABLES)->not->toBeEmpty();
    foreach (RequiredColumns::TABLES as $table => $columns) {
        expect($table)->toMatch('/^[a-z_]+$/');
        expect($columns)->not->toBeEmpty()->and($columns)->toBe(array_values(array_unique($columns)));
        foreach ($columns as $column) {
            expect($column)->toMatch('/^[a-z_]+$/');
        }
    }
    expect(array_keys(RequiredColumns::TABLES))->toContain('orders', 'ledger_invoices', 'ledger_invoice_items');
});

test('every listed table is named in the source of the raw queries', function () {
    $source = '';
    $files  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() === 'php' && $file->getFilename() !== 'RequiredColumns.php') {
            $source .= file_get_contents($file->getPathname());
        }
    }
    foreach (array_keys(RequiredColumns::TABLES) as $table) {
        expect($source)->toContain("'" . $table . "'");
    }
});
