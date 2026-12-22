# SDK Runtime 4 release checklist

- Test the generator and regenerated SDKs against the 4.x contract. Check service-specific authentication and parameter styles against the [migration guide](docs/MIGRATING.md).
- Verify external token providers for integrations using interactive authorization or OpenID Connect before migrating them.
- Use released versions of SDK Client and Typed Array before a stable release. Repeat the clean install, CI and release preflight against those packages.
- Change VERSION only for an approved release. See [RELEASING.md](RELEASING.md).
