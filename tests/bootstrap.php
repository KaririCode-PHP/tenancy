<?php

declare(strict_types=1);

// kariricode/runtime is not on Packagist yet. While it is absent, load
// stand-ins that mirror the public contract of its 4.0.5 release
// (Sandboxable, SandboxSnapshot, RequestSandbox at commit e427144), so
// RuntimeSandboxAdapter and the provider are analysed and tested against
// that contract; an installed runtime wins (ADR-001).

require dirname(__DIR__) . '/vendor/autoload.php';

$standIns = [
    'KaririCode\Runtime\Core\Sandbox\SandboxSnapshot' => 'SandboxSnapshot.php',
    'KaririCode\Runtime\Contract\Sandboxable' => 'Sandboxable.php',
    'KaririCode\Runtime\Core\Sandbox\RequestSandbox' => 'RequestSandbox.php',
];

foreach ($standIns as $symbol => $file) {
    if (!interface_exists($symbol) && !class_exists($symbol)) {
        require __DIR__ . '/Fixture/Runtime/' . $file;
    }
}
