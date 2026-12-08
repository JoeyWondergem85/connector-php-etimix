<?php

declare(strict_types=1);

namespace Productsup\CDE\ContainerApi {
    interface ContainerApiInterface
    {
        public function info(string $message): void;
        public function appendManyToOutputFile(array $products): void;
        public function sendNotification(string $type, string $message): void;
    }
}

namespace App\DataSource\Service {
    function curl_init(string $url): string
    {
        $GLOBALS['requestedUrls'][] = $url;
        return $url;
    }

    function curl_setopt(string $handle, int $option, mixed $value): bool
    {
        if ($option === CURLOPT_POSTFIELDS) {
            $GLOBALS['tokenRequestBody'] = $value;
        }
        return true;
    }

    function curl_exec(string $handle): string
    {
        if (isset($GLOBALS['testPaginatedProducts']) && str_contains($handle, '/api/v2/products?')) {
            parse_str((string) parse_url($handle, PHP_URL_QUERY), $query);
            return json_encode([
                'totalCount' => count($GLOBALS['testPaginatedProducts']),
                'items' => array_slice($GLOBALS['testPaginatedProducts'], (int) $query['offset'], (int) $query['limit']),
            ], JSON_THROW_ON_ERROR);
        }

        return str_contains($handle, '/oauth/')
            ? ($GLOBALS['testTokenResponse'] ?? '{"access_token":"test-token"}')
            : ($GLOBALS['testProductResponse'] ?? json_encode([
                'totalCount' => count($GLOBALS['testProducts']),
                'items' => $GLOBALS['testProducts'],
            ], JSON_THROW_ON_ERROR));
    }

    function curl_error(string $handle): string
    {
        return $GLOBALS['testCurlError'] ?? '';
    }

    function curl_getinfo(string $handle, int $option): int
    {
        return str_contains($handle, '/oauth/')
            ? ($GLOBALS['testTokenHttpCode'] ?? 200)
            : ($GLOBALS['testProductHttpCode'] ?? 200);
    }

    function curl_close(string $handle): void
    {
    }
}

namespace {
    require __DIR__ . '/../src/DataSource/Service/ImportService.php';

    use App\DataSource\Service\ImportService;
    use Productsup\CDE\ContainerApi\ContainerApiInterface;

    class OutputCollector implements ContainerApiInterface
    {
        public array $rows = [];
        public string $notification = '';
        public array $logs = [];

        public function info(string $message): void
        {
            $this->logs[] = ['info', $message];
        }

        public function error(string $message): void
        {
            $this->logs[] = ['error', $message];
        }

        public function appendManyToOutputFile(array $products): void
        {
            $this->rows = $products;
        }

        public function sendNotification(string $type, string $message): void
        {
            $this->notification = $message;
        }
    }

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $GLOBALS['testProducts'] = [
        [
            'productId' => 101,
            'statusCode' => 'product-status',
            'technicalDescription' => [['language' => 'nl-NL', 'value' => 'Product description']],
            'featureGroups' => [[
                'features' => [[
                    'etimId' => 'EF000001',
                    'translations' => [['languageCode' => 'nl-NL', 'description' => 'Length']],
                    'type' => 'N',
                    'value' => ['featureValue' => '42'],
                ]],
            ]],
            'tradeProducts' => [
                [
                    'TradeProductId' => 201,
                    'statusCode' => 'first-trade-status',
                    'suppliersPartnumber' => 'first',
                    'orderableIndicator' => false,
                    'grossWeight' => 1.5,
                    'prices' => [['value' => 10]],
                ],
                [
                    'TradeProductId' => 202,
                    'statusCode' => 'second-trade-status',
                    'suppliersPartnumber' => 'second',
                    'discountGroupCode' => null,
                ],
            ],
        ],
        [
            'productId' => 102,
            'tradeProducts' => [['TradeProductId' => 203, 'leadtime' => 3]],
        ],
        ['productId' => 103, 'tradeProducts' => []],
    ];

    $baseApiUrl = 'https://customer.example.test';
    $GLOBALS['requestedUrls'] = [];
    $collector = new OutputCollector();
    (new ImportService($collector, 'numbered', 'customer-id', 'customer-secret', $baseApiUrl))->run();
    check(in_array($baseApiUrl . '/oauth/access_token', $GLOBALS['requestedUrls'], true), 'configured base URL must be used for OAuth');
    check(in_array($baseApiUrl . '/api/v2/products?limit=1000&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'unset limit must default to 1000');
    parse_str($GLOBALS['tokenRequestBody'], $tokenRequest);
    check($tokenRequest['client_id'] === 'customer-id' && $tokenRequest['client_secret'] === 'customer-secret', 'configured OAuth credentials must be used');
    check(
        count(array_filter($collector->logs, static fn (array $log): bool => str_contains($log[1], 'offset 0, items 3, totalCount 3'))) === 1,
        'page logs should contain offset and item count'
    );
    check(!str_contains(json_encode($collector->logs, JSON_THROW_ON_ERROR), 'customer-secret'), 'logs must not contain credentials');
    check(count($collector->rows) === 3, 'numbered mode should emit one row per product');
    check(str_contains($collector->notification, '3 rows'), 'notification must count output rows');
    $first = $collector->rows[0];
    check($first['product_productId'] === 101, 'product ID must be prefixed');
    check($first['product_statusCode'] === 'product-status', 'product field must be prefixed');
    check($first['product_EF000001_Length'] === '42', 'feature must be prefixed');
    check($first['product_technicalDescription_nl-NL'] === 'Product description', 'description must be prefixed');
    check($first['tradeproduct_1_TradeProductId'] === 201, 'first trade ID is missing');
    check($first['tradeproduct_2_TradeProductId'] === 202, 'second trade ID is missing');
    check($first['tradeproduct_1_statusCode'] === 'first-trade-status', 'overlapping fields must not collide');
    check($first['tradeproduct_2_discountGroupCode'] === null, 'nullable scalar must be preserved');
    check($first['tradeproduct_1_orderableIndicator'] === false, 'boolean must be preserved');
    check($first['tradeproduct_1_grossWeight'] === 1.5, 'number must be preserved');
    check(!array_key_exists('tradeproduct_1_prices', $first), 'nested collections must be excluded');
    check($collector->rows[1]['tradeproduct_1_leadtime'] === 3, 'single trade product must be included');
    check(!array_key_exists('tradeproduct_1_TradeProductId', $collector->rows[2]), 'empty trade list must leave product-only row');

    $GLOBALS['requestedUrls'] = [];
    (new ImportService(new OutputCollector(), 'numbered', 'customer-id', 'customer-secret', $baseApiUrl . '/'))->run();
    check(in_array($baseApiUrl . '/oauth/access_token', $GLOBALS['requestedUrls'], true), 'trailing slash must not duplicate OAuth separator');
    check(in_array($baseApiUrl . '/api/v2/products?limit=1000&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'trailing slash must not duplicate products separator');

    $collector = new OutputCollector();
    (new ImportService($collector, 'numbered', 'fallback-id', 'fallback-secret', 'not-a-url'))->run('option-id', 'option-secret', $baseApiUrl);
    parse_str($GLOBALS['tokenRequestBody'], $optionRequest);
    check($optionRequest['client_id'] === 'option-id' && $optionRequest['client_secret'] === 'option-secret', 'CLI options must override configured environment values');
    check(count($collector->rows) === 3, 'CLI options should produce the same output as environment settings');

    $GLOBALS['testPaginatedProducts'] = $GLOBALS['testProducts'];
    $GLOBALS['requestedUrls'] = [];
    $collector = new OutputCollector();
    (new ImportService($collector, 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, '1'))->run(null, null, null, '2');
    check(count($collector->rows) === 3, 'custom limit must still import products from subsequent pages');
    check(in_array($baseApiUrl . '/api/v2/products?limit=2&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'CLI limit must override configured limit');
    check(in_array($baseApiUrl . '/api/v2/products?limit=2&offset=2&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'second page must use configured limit as offset step');
    check(count($GLOBALS['requestedUrls']) === 3, 'pagination must stop after totalCount is reached');

    $GLOBALS['requestedUrls'] = [];
    $collector = new OutputCollector();
    (new ImportService($collector, 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, '1'))->run();
    check(count($collector->rows) === 3, 'configured limit must import beyond the former two-page cap');
    check(in_array($baseApiUrl . '/api/v2/products?limit=1&offset=2&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'third page must be fetched');
    check(count($GLOBALS['requestedUrls']) === 4, 'configured limit should stop after all three pages');
    unset($GLOBALS['testPaginatedProducts']);

    foreach (['1001', '250000'] as $allowedLimit) {
        $GLOBALS['requestedUrls'] = [];
        (new ImportService(new OutputCollector(), 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, $allowedLimit))->run();
        check(in_array($baseApiUrl . '/api/v2/products?limit=' . $allowedLimit . '&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'limits above 1000 through 250000 must be accepted');
    }

    foreach (['', '   ', "\u{00A0}", "\u{2003}"] as $blankLimit) {
        $GLOBALS['requestedUrls'] = [];
        (new ImportService(new OutputCollector(), 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, $blankLimit))->run();
        check(in_array($baseApiUrl . '/api/v2/products?limit=1000&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'blank configured limit must default to 1000');

        $GLOBALS['requestedUrls'] = [];
        (new ImportService(new OutputCollector(), 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, '2'))->run(null, null, null, $blankLimit);
        check(in_array($baseApiUrl . '/api/v2/products?limit=2&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'blank CLI limit must use configured limit');

        $GLOBALS['requestedUrls'] = [];
        (new ImportService(new OutputCollector(), 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, $blankLimit))->run(null, null, null, $blankLimit);
        check(in_array($baseApiUrl . '/api/v2/products?limit=1000&offset=0&excludeNulls=true', $GLOBALS['requestedUrls'], true), 'blank CLI and configured limits must default to 1000');
    }

    $collector = new OutputCollector();
    (new ImportService($collector, 'repeated', 'customer-id', 'customer-secret', $baseApiUrl))->run();
    check(count($collector->rows) === 4, 'repeated mode should emit one row per trade product and preserve empty products');
    check(str_contains($collector->notification, '4 rows'), 'repeated notification must count output rows');
    check($collector->rows[0]['product_productId'] === 101 && $collector->rows[1]['product_productId'] === 101, 'product fields must repeat');
    check($collector->rows[0]['tradeproduct_TradeProductId'] === 201, 'first repeated trade ID is missing');
    check($collector->rows[1]['tradeproduct_TradeProductId'] === 202, 'second repeated trade ID is missing');
    check($collector->rows[1]['product_EF000001_Length'] === '42', 'features must repeat');
    check(!array_key_exists('tradeproduct_1_TradeProductId', $collector->rows[0]), 'repeated mode must not number columns');
    check($collector->rows[2]['tradeproduct_TradeProductId'] === 203, 'single trade product must have its own row');
    check($collector->rows[3]['product_productId'] === 103 && !array_key_exists('tradeproduct_TradeProductId', $collector->rows[3]), 'empty trade list must leave product-only row');

    foreach ([
        ['testTokenHttpCode', 401, 'OAuth request failed (HTTP 401)'],
        ['testTokenResponse', '{"error":"invalid_client"}', 'OAuth response did not contain an access token'],
        ['testTokenResponse', 'invalid-json', 'OAuth response was not valid JSON'],
        ['testProductHttpCode', 500, 'Products request failed (HTTP 500'],
        ['testProductResponse', 'invalid-json', 'Products response was not valid JSON'],
        ['testProductResponse', '{"totalCount":0,"items":[]}', 'Products response contained no importable products'],
        ['testProductResponse', '{"totalCount":2,"items":[{}]}', 'Products response contained no importable products'],
        ['testProductResponse', '{"totalCount":1}', 'Products response did not contain an items array'],
        ['testCurlError', 'secret transport details', 'OAuth request failed (transport error'],
    ] as [$setting, $value, $expectedMessage]) {
        $GLOBALS[$setting] = $value;
        $collector = new OutputCollector();
        try {
            (new ImportService($collector, 'numbered', 'customer-id', 'customer-secret', $baseApiUrl))->run();
            throw new \RuntimeException('Expected import failure: ' . $setting);
        } catch (\RuntimeException $e) {
            check(str_contains($e->getMessage(), $expectedMessage), 'failure should report its stage: ' . $setting);
            check(!str_contains($e->getMessage(), 'secret'), 'failure must not disclose secrets: ' . $setting);
            check($collector->rows === [] && $collector->notification === '', 'failure must not report a successful import: ' . $setting);
            check(count(array_filter($collector->logs, static fn (array $log): bool => $log[0] === 'error')) > 0, 'failure must be visible in application logs: ' . $setting);
            check(!str_contains(json_encode($collector->logs, JSON_THROW_ON_ERROR), 'secret'), 'error logs must not disclose secrets: ' . $setting);
        }
        unset($GLOBALS[$setting]);
    }

    try {
        (new ImportService(new OutputCollector(), 'invalid', 'customer-id', 'customer-secret', $baseApiUrl))->run();
        throw new \RuntimeException('invalid mode must fail');
    } catch (\InvalidArgumentException $e) {
        check(str_contains($e->getMessage(), 'TRADE_PRODUCT_MODE'), 'invalid mode error should identify the variable');
    }

    foreach ([
        ['', 'customer-secret', $baseApiUrl, 'ETIMIX_CLIENT_ID'],
        ['customer-id', '', $baseApiUrl, 'ETIMIX_CLIENT_SECRET'],
        ['customer-id', 'customer-secret', 'http://customer.example.test', 'ETIMIX_BASEAPI_URL'],
        ['customer-id', 'customer-secret', $baseApiUrl . '/api/v2/products', 'ETIMIX_BASEAPI_URL'],
        ['customer-id', 'customer-secret', $baseApiUrl . '?x=1', 'ETIMIX_BASEAPI_URL'],
    ] as [$id, $secret, $url, $errorField]) {
        $GLOBALS['requestedUrls'] = [];
        try {
            (new ImportService(new OutputCollector(), 'numbered', $id, $secret, $url))->run();
            throw new \RuntimeException('invalid configuration must fail');
        } catch (\InvalidArgumentException $e) {
            check(str_contains($e->getMessage(), $errorField), 'error should identify the invalid configuration field');
            check($GLOBALS['requestedUrls'] === [], 'invalid configuration must not trigger HTTP requests');
        }
    }

    foreach (['0', '-1', '1.5', '250001', 'abc'] as $invalidLimit) {
        $GLOBALS['requestedUrls'] = [];
        try {
            (new ImportService(new OutputCollector(), 'numbered', 'customer-id', 'customer-secret', $baseApiUrl, $invalidLimit))->run();
            throw new \RuntimeException('invalid limit must fail');
        } catch (\InvalidArgumentException $e) {
            check(str_contains($e->getMessage(), 'ETIMIX_PRODUCTS_LIMIT'), 'invalid limit must identify its setting');
            check($GLOBALS['requestedUrls'] === [], 'invalid limit must not trigger HTTP requests');
        }
    }

    echo "Import mapping checks passed.\n";
}
