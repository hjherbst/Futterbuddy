# Futterbuddy

WordPress-Plugin: mobile-first Webapp zum Aufstellen und Entsorgen von Haustierfutter inkl. Historie und Undo.

## Updates über GitHub Releases

1. Version in `futterbuddy.php` (`Version:` und `FUTTERBUDDY_VERSION`) und `readme.txt` (`Stable tag:`) anheben.
2. Committen und pushen.
3. Tag setzen und pushen:

```bash
git tag v1.0.2
git push origin v1.0.2
```

GitHub Actions baut `futterbuddy.zip` und hängt es an den Release. Installierte Sites holen das Update über plugin-update-checker.

## Entwicklung

Plugin-Root liegt unter `wp-content/plugins/futterbuddy/` und ist gleichzeitig dieses Git-Repository.
