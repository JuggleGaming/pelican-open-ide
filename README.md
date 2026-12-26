# Open in IDE

A [Pelican Panel](https://pelican.dev) plugin that adds an **Open in IDE** button to a server's file list and file editor. It opens the server in VS Code or in a JetBrains IDE and signs the IDE in to the panel.

The IDE needs its Pelican extension:

- **VS Code**: [Pelican Servers (unofficial)](https://marketplace.visualstudio.com/items?itemName=JoanFo1456.pelican-servers)
- **JetBrains IDEs** (IntelliJ IDEA, PhpStorm, WebStorm, PyCharm, GoLand, CLion, Rider, RubyMine, RustRover): [Pelican Panel Integration (unofficial)](https://plugins.jetbrains.com/plugin/37176-pelican-panel-integration-unofficial-), opened through the JetBrains Toolbox

Requires Pelican Panel `1.0.0-rc.5` or newer.

## Choosing the IDE

- Without a default IDE, the button asks which IDE to open. With **Always use this IDE** switched on, **Open** also makes it the default.
- With a default IDE, the button opens it straight away and is labelled with its name ("Open in PhpStorm").
- Under **Profile → IDE** each user picks a **Default IDE**, or **Ask every time** to be asked on every click again.

The selection offers the IDEs installed on the user's computers. A browser cannot see which programs are installed, so an IDE counts as installed once it has signed in to the panel through the button, or when the user ticks it under **Profile → IDE → Installed IDEs**. While none is known, every available IDE is offered, and **Show all IDEs** in the selection shows the rest.

## Settings

On the plugin list, the plugin's settings choose:

| Setting | `.env` key | Default |
|:--|:--|:--|
| Available IDEs | `OPEN_IN_IDE_ENABLED` | VS Code and all JetBrains IDEs |
| One-time code lifetime | `OPEN_IN_IDE_CODE_TTL` | `120` seconds |
| API key name (`{ide}`, `{device}`) | `OPEN_IN_IDE_KEY_MEMO` | `{ide} ({device})` |

## What happens on click

1. The panel creates a random one-time code (64 characters, stored in the cache only as a SHA-256 hash).
2. The browser opens `vscode://joanfo1456.pelican-servers/open?…` or `jetbrains://<ide>/pelican/open?…` with the panel, the server, the folder or file and the code. The link never contains a key.
3. The IDE exchanges the code for an account API key with `POST /open-in-ide/exchange`. Each code works once, only for the user and server it was made for, and only while the user can still read the server's files. The endpoint allows 10 requests per minute.

The keys show up under **Profile → API Keys** as e.g. "PhpStorm (MacBook)" and can be revoked there. Behind a reverse proxy, set `TRUSTED_PROXIES`, or all users share one rate limit.

This plugin is based on
https://github.com/JoanFo1456/vscode-open & https://github.com/JuggleGaming/intellij-open

## License

AGPL-3.0
