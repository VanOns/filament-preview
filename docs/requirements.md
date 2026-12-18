# Requirements

Before installing and using Filament Preview, please ensure your environment meets the requirements below.

## Supported versions

The package has been tested and verified to work with the following versions:

- PHP: 8.2 and higher
- Laravel: 12 and 13
- Filament: 4.17 and higher, and 5.10 and higher

## Front-end

- The preview is shown in an iframe on the same domain as the panel. Make sure your front-end doesn't forbid that,
  for example through an `X-Frame-Options: DENY` header or a `frame-ancestors 'none'` Content Security Policy.
- Inline editing needs no front-end changes: the package adds its script to the HTML of every preview.

## Compatibility

While the package is specifically tested with the versions listed above, it may also work with other versions of PHP, Laravel,
and Filament. However, these versions have not been officially tested, and compatibility cannot be guaranteed. If you encounter
any issues using different versions, please report them so that we can investigate and potentially extend support.
