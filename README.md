# Aether Page Builder

The page builder shared by the UAMS Aether Statamic add-ons. It lives in its own add-on so that each Aether add-on that offers pages builds them from one set of blocks instead of carrying a copy. The decision is recorded in [the decision log](docs/DECISIONS.md).

This repository starts as the set-up from the add-on template: a service provider, tests and the gate. The page builder's code moves in through later tickets.

## Requirements

- PHP 8.4 or later
- Statamic 6.35 or later

## Installation

```bash
composer require uams-web/aether-page-builder
```

The add-on registers itself through Statamic's add-on discovery. To change its settings, publish the configuration file:

```bash
php artisan vendor:publish --tag=aether-page-builder-config
```

## Development

[The development guide](docs/DEVELOPMENT.md) covers developing against a host application and the commands to run. [The submission checklist](docs/SUBMISSION.md) covers the Packagist and Marketplace steps.

The add-on's gate is `composer ci`.

## License

MIT. See [`LICENSE`](LICENSE).
