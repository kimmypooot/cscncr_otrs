# Vendored libraries

Plain PHP libraries that have no Composer package in this project and are
therefore loaded with an explicit `require_once` rather than through the
autoloader. Nothing here is under `public/` — these are never served.

## fpdf/ — FPDF 1.86 (2023-06-25), Olivier Plathey

Byte-identical copy of the legacy app's `admin/hrd/fpdf/` (`fpdf.php` plus the
core-font metrics in `font/`; the `makefont/` authoring tool and `fpdf.css` are
not needed at runtime and were left behind). FPDF is released for any use,
including commercial, with no restriction.

**Why FPDF and not a modern PDF library.** Two reasons, in order:

 1. The certificate layout must keep matching what the office already issues,
    and the existing output comes from this exact generator.
 2. This host has **no GD and no Imagick** (and `exec`/`proc_open` are in
    `disable_functions`, so shelling out to a PDF tool is impossible too).
    FPDF 1.86 parses JPEG and PNG itself — including the alpha channel of a
    colour-type-6 PNG, which it extracts with `gzcompress` rather than GD. Only
    GIF support needs GD, and nothing here uses GIF. See
    `CertificatePdfTest`, which draws the artwork and the signature with GD absent.

Loaded by `App\Support\CertificatePdf`. Do not edit the vendored source; if it
ever needs patching, record the patch here.

## phpqrcode/ — PHP QR Code, Dominik Dzienia (LGPL 3, see its LICENSE)

Byte-identical copy of the legacy app's `phpqrcode/`. Only its encoder is used,
by `App\Services\QrCodeService`, so this app does not need the legacy folder to
draw a QR code. Do not edit it.

## resources/fonts/fpdf/ — Carlito and Roboto, converted for FPDF

Carlito (SIL Open Font License, `Carlito-OFL.txt`) has the same letter widths as
Calibri, which cannot be published here. Roboto 2.138 is Apache 2.0
(`Roboto-LICENSE.txt`). Each `.php` and `.z` pair is the output of FPDF 1.86's own
`makefont.php <font>.ttf cp1252 1 1`: Western European letters only.
