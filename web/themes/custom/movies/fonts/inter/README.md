# Inter 3.010

The original Light and Medium WOFF2 files are in Git at commit 04e887a.
Use those sources for regeneration. The six files here are disjoint
subsets per weight. Commit the generated WOFF2 files directly.

- Core covers English, Ukrainian, Latin Extended-A, common Cyrillic and punctuation.
- Extra covers less common scripts, diacritics and extended letters.
- Symbols covers additional signs, arrows, maths and private-use glyphs.

For each face, copy its unicode-range list from css/base.css into a text file
without the CSS property name or semicolon. Use FontTools 4.69.1 and Brotli
1.2.1 in a temporary environment. For example, for the Light core subset

```sh
pyftsubset Inter-Light.woff2 --recalc-bounds --flavor=woff2 --unicodes-file=core.txt \
  --layout-features=kern,liga,clig,ccmp,mark,mkmk,locl,rlig,calt \
  --name-IDs='*' --name-languages='*' --name-legacy \
  --output-file=inter-300-core.woff2
```

When changing the split, keep CSS ranges aligned with the actual cmap.
Declaring missing characters can trigger unnecessary downloads for system
fallback glyphs. Verify all 2,529 original
code points per weight remain covered.
