# Blade version of the starter theme

These files are the Blade equivalent of the Crom templates in `resources/views`. Crom doesn't use them as long as the `.crom.html` files exist.

To switch the site to Blade:

1. Move everything in this folder up one level, into `resources/views`, keeping the folder structure.
2. Delete the `.crom.html` files with the same names. Crom templates win when both versions exist.

You can also mix the two: any template can be Crom or Blade, and layouts and partials work across engines.
