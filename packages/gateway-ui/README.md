# Gateway UI

Gateway UI packages the approved GW-CMS interface patterns for Laravel Blade projects. The [GW-CMS design guide](../../DESIGN.md) identifies the original screens and the expected behavior. The gallery uses the package's own components with sample records.

## Review an interface change

Open GW-CMS in VS Code and start the [local gallery](gallery/README.md) from its terminal. Open the gallery URL in VS Code's integrated browser or your normal desktop browser. Use it to compare both document upload sizes, the uploaded-file preview, list filters, dashboard cards, status badges, the Permits checklist, record and file actions, and DND toasts. Review at desktop width and try the actions with the keyboard as well as the mouse.

Edit the Blade views, CSS, or JavaScript under `resources/`, then reload the gallery. Check the states the change can affect, such as pending saves, empty and locked uploads, cancelled replacements, and several toasts arriving together. The gallery uses sample data. App integrations supply their own documents, filter queries, validation, and permissions.

## Install in another Laravel app

The package targets Laravel 12 and PHP 8.2 or newer. For local development, add the `packages/gateway-ui` checkout as a Composer path repository in the consuming app, then require `gateway/ui`. Publish its assets with `php artisan vendor:publish --tag=gateway-ui-assets` and include `<x-gateway-ui::assets />` once in the app layout. For a shared release, configure access to the package's Git repository or a private Composer registry and let the consuming app record the installed version in `composer.lock`.

For an app checked out next to `GW-CMS`, run these commands from that app's root:

```powershell
composer config repositories.gateway-ui path ../GW-CMS/packages/gateway-ui
composer require 'gateway/ui:@dev'
php artisan vendor:publish --tag=gateway-ui-assets
```

This checkout is the initial local package. Use a tagged dependency in consuming apps once the shared repository and its first release are available.

Add this rule to the consuming project's `AGENTS.md` or starter template:

> Use the installed `gateway/ui` Blade components and their behavior for Gateway UI patterns. Use the package gallery to review a pattern and document project-specific exceptions here.

### Use an upload field

Use a full-row dropzone for a standalone document and add `:compact="true" :full="false"` for a small upload beside other fields. Render the shared preview dialog once on the page. Place the field inside the consuming application's `multipart/form-data` form.

```blade
<x-gateway-ui::file-dropzone
    id="building-permit"
    name="building_permit"
    title="Building Permit"
    accept=".pdf,.png,.jpg,.jpeg"
    formats="PDF, PNG or JPEG"
    :compact="true"
    :full="false"
/>
<x-gateway-ui::file-preview-dialog />
```

For an existing attachment, pass `file` metadata with its name and the app's authorized preview and download URLs. Any client-side file checks provide early feedback. The consuming application validates, authorizes, and persists the upload and any requested replacement or removal.

## Release an improvement

Review the change in the gallery and record changes to appearance, behavior, or component inputs in the release notes. Tag the package in its own Git repository when it is ready to share. Use a patch release for compatible fixes, a minor release for compatible additions, and a major release for breaking changes once the API is stable. When an app is ready to adopt the version, update the dependency and republish the package-managed assets with `php artisan vendor:publish --tag=gateway-ui-assets --force`. A fresh installation should use the dependency range in the project starter.
