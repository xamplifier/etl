# Extract Transform Load library

## Requirements

- PHP 8.3 or newer (tested on PHP 8.3 through 8.5)
- Laravel / Illuminate 10 through 13
- League CSV 9.28.1 or newer
- Carbon 2.72.6 or Carbon 3.8.4 or newer

The package's public extractor, transformer, entity, loader, and `EtlModel`
interfaces remain unchanged. Carbon date transformations continue to return
mutable `Carbon\Carbon` instances under both supported Carbon major versions.

## Development

```bash
composer update
composer test
composer analyse
composer audit --locked
```
