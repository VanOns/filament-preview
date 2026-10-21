# Requirements

Before installing and using Filament Preview, please ensure your environment meets the requirements below.

## Supported versions

The package has been tested and verified to work with the following versions:

- PHP: 8.2 and higher
- Laravel: 11, 12 and 13
- Filament: 4 and 5

## Front-end

- The preview is shown in an iframe on the same domain as the panel. Make sure your front-end doesn't forbid that,
  for example through an `X-Frame-Options: DENY` header or a `frame-ancestors 'none'` Content Security Policy.
- Inline editing needs a JavaScript bundler, such as Vite, to import the front-end script from the package.

## Compatibility

While the package is specifically tested with the versions listed above, it may also work with other versions of PHP, Laravel,
and Filament. However, these versions have not been officially tested, and compatibility cannot be guaranteed. If you encounter
any issues using different versions, please report them so that we can investigate and potentially extend support.
