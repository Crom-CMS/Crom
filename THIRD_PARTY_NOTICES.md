# Third-party notices

Crom redistributes or depends on the following third-party software. Licenses are compatible with the MIT license of this package.

## Composer dependencies (direct)

| Package | License |
|---|---|
| laravel/framework | MIT |
| livewire/livewire | MIT |
| league/commonmark | BSD-3-Clause |
| symfony/yaml | MIT |
| symfony/process | MIT |
| webonyx/graphql-php | MIT |

Transitive dependencies are resolved by Composer; run `composer licenses` in a project that requires `crom/crom` for the full tree.

## Bundled assets

| Asset | License | Location |
|---|---|---|
| Inter font family | SIL Open Font License 1.1 | `resources/fonts/inter/` (see `OFL.txt`) |
| Control panel CSS/JS (built with Tailwind / Alpine via Vite) | MIT (build tooling); Crom source under MIT | `resources/dist/` |

Icons used in the control panel are inline SVG authored for Crom or simple geometric marks — not copied from another CMS brand kit.
