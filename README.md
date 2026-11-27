# Connectato for PrestaShop

Connectato's delivery options at the PrestaShop checkout: each option with its price, the pickup point map, the chosen point saved on the order, and the shop's orders sent to Connectato.

## Requirements

- PrestaShop 8.0 to 9.x
- PHP 7.2.5 or newer, with the curl and json extensions

## Development

Everything runs in Docker:

```sh
make up      # two shops: PrestaShop 8.0 (PHP 7.2) and 9.2 (PHP 8.5)
make deps    # the autoloader, the tools, the test runner
make check   # lint, code style, PHPStan, tests in both shops
```

The shops answer on http://localhost:8081 and http://localhost:8091 (back office at `/admin-dev`).

To connect a shop to a Connectato running on this machine: `make tunnel SHOP=ps9`, then `make tunnel-stop`.
