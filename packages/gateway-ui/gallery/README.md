# Gateway UI gallery

Open this repository in VS Code. From its root, run:

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8018 packages/gateway-ui/gallery/index.php
```

Open [http://127.0.0.1:8018](http://127.0.0.1:8018) at desktop width. Stop the server with Ctrl+C. The gallery uses GW-CMS's installed Composer dependencies and bootstraps its Laravel application to register the package provider. It does not add application routes or save sample data. It is a local development preview; do not expose this server to the network. Edit the package files and reload to inspect changes.
