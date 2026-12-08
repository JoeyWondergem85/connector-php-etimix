<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

foreach (['ETIMIX_CLIENT_ID', 'ETIMIX_CLIENT_SECRET', 'ETIMIX_BASEAPI_URL', 'ETIMIX_PRODUCTS_LIMIT'] as $name) {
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

$configured = new BufferedOutput();
$configuredStatus = $app->run(new ArrayInput([
    'command' => 'connector:run:import',
    '--etimix_client_id' => 'test-id',
    '--etimix_client_secret' => 'test-secret',
    '--etimix_baseapi_url' => 'https://example.test',
    '--etimix_products_limit' => '0',
]), $configured);

if ($configuredStatus !== 1 || !str_contains($configured->fetch(), 'ETIMIX_PRODUCTS_LIMIT')) {
    throw new RuntimeException('CLI limit option must reach import validation without requiring environment variables.');
}

foreach (['', "\u{00A0}"] as $blankLimit) {
    $blankOption = new BufferedOutput();
    $blankOptionStatus = $app->run(new ArrayInput([
        'command' => 'connector:run:import',
        '--etimix_client_id' => 'test-id',
        '--etimix_client_secret' => 'test-secret',
        '--etimix_baseapi_url' => 'not-a-url',
        '--etimix_products_limit' => $blankLimit,
    ]), $blankOption);

    if ($blankOptionStatus !== 1 || !str_contains($blankOption->fetch(), 'ETIMIX_BASEAPI_URL')) {
        throw new RuntimeException('Blank CLI limit must use the default and reach URL validation.');
    }
}

$_ENV['ETIMIX_CLIENT_ID'] = 'test-id';
$_ENV['ETIMIX_CLIENT_SECRET'] = 'test-secret';
$_ENV['ETIMIX_BASEAPI_URL'] = 'not-a-url';
foreach (['', "\u{00A0}"] as $blankLimit) {
    $_ENV['ETIMIX_PRODUCTS_LIMIT'] = $blankLimit;
    $envApp = new Application(new Kernel('test', true));
    $envApp->setAutoExit(false);
    $envApp->setCatchExceptions(false);
    $environment = new BufferedOutput();
    $envStatus = $envApp->run(new ArrayInput([
        'command' => 'connector:run:import',
    ]), $environment);

    if ($envStatus !== 1 || !str_contains($environment->fetch(), 'ETIMIX_BASEAPI_URL')) {
        throw new RuntimeException('Blank environment limit must use the default and reach URL validation.');
    }
}

$_ENV['ETIMIX_PRODUCTS_LIMIT'] = '250001';
$invalidEnvApp = new Application(new Kernel('test', true));
$invalidEnvApp->setAutoExit(false);
$invalidEnvApp->setCatchExceptions(false);
$invalidEnvironment = new BufferedOutput();
$invalidEnvStatus = $invalidEnvApp->run(new ArrayInput([
    'command' => 'connector:run:import',
]), $invalidEnvironment);

if ($invalidEnvStatus !== 1 || !str_contains($invalidEnvironment->fetch(), 'ETIMIX_PRODUCTS_LIMIT')) {
    throw new RuntimeException('Environment variable execution mode must still reject invalid limits.');
}

echo "Import command health checks passed.\n";
