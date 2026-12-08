# Etimix Productsup connector

## Customer-specific Etimix settings

This connector expects Productsup's **Environment variable** execution mode. In the Dev Portal, add these required **Individual configuration** fields; values supplied by each customer become the corresponding environment variables at runtime:

| Command option | Field type | Runtime variable |
| --- | --- | --- |
| `etimix_client_id` | `input` | `ETIMIX_CLIENT_ID` |
| `etimix_client_secret` | `password` | `ETIMIX_CLIENT_SECRET` |
| `etimix_products_url` | `input` | `ETIMIX_PRODUCTS_URL` |

Set the products URL to the full HTTPS endpoint without query parameters (for example `https://api.etimix.com/api/v2/products`). The connector appends its own pagination parameters. The OAuth token endpoint remains `https://api.etimix.com/oauth/access_token` for all customers. Do not commit credentials to `.env`; for local runs, supply these variables outside version control.

Productsup's execution mode is fixed when the connector is created. If your connector uses **Command options** instead, these fields would become `--etimix_client_id`, etc. and would not work with this environment-variable implementation. If Productsup has an Etimix Authentication provider, use that for per-customer credentials instead of a password field (and wire the corresponding `PUP_AUTH_` variables).

The build health check may run `connector:run:import --help` before customer settings are provided. Help does not require these variables; running the import does.

## Trade-product output

The import reads `/api/v2/products` and writes product and trade-product fields to Productsup. Set the `TRADE_PRODUCT_MODE` environment variable in the connector runtime to choose the output layout:

| Value | Output |
| --- | --- |
| `numbered` (default) | One row per product, with `tradeproduct_1_TradeProductId`, `tradeproduct_2_TradeProductId`, etc. |
| `repeated` | One row per trade product, with `tradeproduct_TradeProductId`; product columns repeat in each row. |

Both modes include one product-only row when `tradeProducts` is empty. Every existing product column, including technical descriptions and ETIM features, now begins with `product_` (for example `product_productId`); this changes the previous output column names. Trade-product columns include scalar values only; nested prices, media, packages, related trade products, custom fields, and multilingual descriptions are not exported.

The `repeated` mode is intended to test whether Productsup accepts multiple output rows with the same `product_productId`; this connector does not deduplicate them. An unsupported `TRADE_PRODUCT_MODE` value fails the import instead of silently choosing a layout.
