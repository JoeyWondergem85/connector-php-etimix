# Etimix Productsup connector

## Customer-specific Etimix settings

This connector supports both Productsup execution modes. In the Dev Portal, add these required **Individual configuration** fields; in **Environment variable** mode they become the listed variables, and in **Command options** mode they become `--etimix_client_id`, `--etimix_client_secret`, and `--etimix_baseapi_url`:

| Command option | Field type | Runtime variable |
| --- | --- | --- |
| `etimix_client_id` | `input` | `ETIMIX_CLIENT_ID` |
| `etimix_client_secret` | `password` | `ETIMIX_CLIENT_SECRET` |
| `etimix_baseapi_url` | `input` | `ETIMIX_BASEAPI_URL` |
| `etimix_products_limit` (optional) | `input` | `ETIMIX_PRODUCTS_LIMIT` |

Set the API base URL to the HTTPS origin (for example `https://api.etimix.com`, optionally with a trailing slash). The connector calls `/oauth/access_token` and `/api/v2/products` on that origin and appends pagination parameters to the products request. Replace the old `etimix_products_url` Individual configuration field with `etimix_baseapi_url` for each site; the old name is no longer read. Do not commit credentials to `.env`; for local runs, supply these variables outside version control.

The optional `etimix_products_limit` sets products per API request. Leave it unset or whitespace-only for the default of `1000`; values must be whole numbers from `1` to `250000`. A blank command option falls back to the environment variable when set, then to `1000`. The connector requests subsequent pages until the API reports all products or returns no more items.

Productsup's execution mode is fixed when the connector is created. A command option overrides the corresponding environment variable when supplied; omitted options fall back to their environment variables. **Environment variable mode is preferable for credentials:** command-option mode can expose the client secret in process commands and execution logs. If Productsup has an Etimix Authentication provider, use that for per-customer credentials instead of a password field (and wire the corresponding `PUP_AUTH_` variables).

The build health check may run `connector:run:import --help` before customer settings are provided. Help does not require these variables; running the import does.

## Trade-product output

The import reads `/api/v2/products` and writes product and trade-product fields to Productsup. Set the `TRADE_PRODUCT_MODE` environment variable in the connector runtime to choose the output layout:

| Value | Output |
| --- | --- |
| `numbered` (default) | One row per product, with `tradeproduct_1_TradeProductId`, `tradeproduct_2_TradeProductId`, etc. |
| `repeated` | One row per trade product, with `tradeproduct_TradeProductId`; product columns repeat in each row. |

Both modes include one product-only row when `tradeProducts` is empty. Every existing product column, including technical descriptions and ETIM features, now begins with `product_` (for example `product_productId`); this changes the previous output column names. Trade-product columns include scalar values only; nested prices, media, packages, related trade products, custom fields, and multilingual descriptions are not exported.

The `repeated` mode is intended to test whether Productsup accepts multiple output rows with the same `product_productId`; this connector does not deduplicate them. An unsupported `TRADE_PRODUCT_MODE` value fails the import instead of silently choosing a layout.

## Import diagnostics

In the Productsup Dev Portal, open your connector's **Utils > Runs** to check the run status and exit code, then **Utils > Logs** for Container API `info` and `error` messages. The Logs page also has a **STDOUT/STDERR** tab for command failures before logging is available. These messages are not printed to the Platform feed view. See [Productsup's monitoring guide](https://help.productsup.com/docs/connector-development/dev-portal/monitoring).

The import logs OAuth and product-request stages, HTTP status, page offset, and item counts without logging credentials, tokens, response bodies, or full URLs. Failed requests, malformed responses, and a zero-row result now fail the run rather than reporting a successful import with an empty file. Productsup's error codes alone cannot identify which upstream condition occurred; check the corresponding connector run log.
