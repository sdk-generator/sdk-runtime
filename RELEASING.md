# Releasing SDK Runtime

Publish a completed line of work only after the owner has explicitly approved the release. A change to `VERSION` on `main` requests publication. Keep the existing value while work continues on a development branch. Composer determines the package version from the immutable Git tag.

1. Publish and verify the required stable versions of Typed Array and SDK Client first. Replace development constraints in the runtime and run `php ci/verify-published.php --preflight`. This check reads the local manifest and makes no network requests.
2. Run the [package checks](CONTRIBUTING.md#checks). Verify the intended consumers against the updated runtime, including the generator CI when generated code is affected. Review the [changelog](CHANGELOG.md) and migration guidance.
3. With release approval, update `VERSION` to the new numeric `X.Y.Z`, update the release notes and merge the reviewed pull request into `main`. The [release workflow](.github/workflows/release.yml) validates dependencies, tests the package, audits advisories and creates the immutable `vX.Y.Z` tag and GitHub Release. Never move an existing tag.
4. Check the workflow result and confirm the tag points to the integrated commit. The workflow installs the tagged runtime in a fresh consumer through GitHub and exercises request encoding and DTO hydration. Verify the same version independently from Packagist before announcing availability.
5. In a separate project phase, rebuild the generator to emit native 4.x SDKs. Test those packages against the stable runtime. Existing 3.x SDKs keep their current dependencies.
