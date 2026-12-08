<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

foreach (['ETIMIX_CLIENT_ID', 'ETIMIX_CLIENT_SECRET', 'ETIMIX_PRODUCTS_URL'] as $name) {
    unset($_ENV[$name], $_SERVER[$name]);
    putenv($name);
}

$app = new Application(new Kernel('test', true));
$app->setAutoExit(false);
$app->setCatchExceptions(false);

$help = new BufferedOutput();
$helpStatus = $app->run(new ArrayInput([
    'command' => 'connector:run:import',
    '--help' => true,
]), $help);

if ($helpStatus !== 0 || !str_contains($help->fetch(), 'connector:run:import')) {
    throw new RuntimeException('Help must work without customer configuration.');
}

$import = new BufferedOutput();
$importStatus = $app->run(new ArrayInput([
    'command' => 'connector:run:import',
]), $import);

if ($importStatus !== 1 || !str_contains($import->fetch(), 'ETIMIX_CLIENT_ID')) {
    throw new RuntimeException('An actual import must still reject missing customer configuration.');
}

echo "Import command health checks passed.\n";
