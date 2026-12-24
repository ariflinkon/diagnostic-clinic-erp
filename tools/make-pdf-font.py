#!/usr/bin/env python3
"""Makes the two fonts of the PDFs from the variable Anek Bangla (OFL).

mPDF reads static TrueType fonts only, and picks "beng" before "bng2" rules. Run on a developer's computer, not on the server:
    pip install fonttools brotli
    python3 tools/make-pdf-font.py AnekBangla[wdth,wght].ttf resources/fonts
"""
import sys

from fontTools.subset import Options, Subsetter
from fontTools.ttLib import TTFont
from fontTools.ttLib.tables import otTables
from fontTools.varLib.instancer import instantiateVariableFont



def coverage(glyphs):
    made = otTables.Coverage()
    made.glyphs = list(glyphs)
    return made


def chained(context):
    """mPDF does not know contextual lookups (type 5). The same rules as chained ones with nothing before and after."""
    if context.Format == 3:
        rules = [(context.Coverage, context.SubstLookupRecord)]
    elif context.Format == 1:
        rules = [([coverage([first]), *[coverage([g]) for g in rule.Input]], rule.SubstLookupRecord)
                 for first, group in zip(context.Coverage.glyphs, context.SubRuleSet) if group for rule in group.SubRule]
    else:
        raise SystemExit("A contextual lookup of a kind this script does not know.")
    made = []
    for inputs, records in rules:
        sub = otTables.ChainContextSubst()
        sub.Format = 3
        sub.BacktrackCoverage, sub.InputCoverage, sub.LookAheadCoverage = [], list(inputs), []
        sub.BacktrackGlyphCount, sub.InputGlyphCount, sub.LookAheadGlyphCount = 0, len(inputs), 0
        sub.SubstLookupRecord, sub.SubstCount = records, len(records)
        made.append(sub)
    return made


source, target = sys.argv[1], sys.argv[2]
UNICODES = [*range(0x20, 0x7F), *range(0xA0, 0x180), *range(0x2B0, 0x300), *range(0x370, 0x400), *range(0x964, 0x966), *range(0x980, 0xA00), *range(0x2010, 0x2070), *range(0x2070, 0x20A0), 0x09F3, 0x200C, 0x200D,
            0x2190, 0x2191, 0x2192, 0x2193, 0x2212, 0x2248, 0x2260, 0x2264, 0x2265, 0x25CC, 0x00D7]
for name, weight in {"Regular": 400, "Bold": 650}.items():
    font = instantiateVariableFont(TTFont(source), {"wght": weight, "wdth": 100})
    options = Options()
    options.layout_features = ["*"]
    options.name_IDs = ["*"]
    options.notdef_outline = True
    options.glyph_names = False
    options.hinting = False
    subsetter = Subsetter(options)
    subsetter.populate(unicodes=UNICODES)
    subsetter.subset(font)
    for lookup in font["GSUB"].table.LookupList.Lookup:
        if lookup.LookupType == 5:
            lookup.SubTable = [new for old in lookup.SubTable for new in chained(old)]
            lookup.LookupType, lookup.SubTableCount = 6, len(lookup.SubTable)
    for record in font["name"].names:
        if record.nameID in (1, 4, 16):
            record.string = f"Anek Bangla PDF {name}"
        elif record.nameID == 6:
            record.string = f"AnekBanglaPDF-{name}"
    font.save(f"{target}/AnekBanglaPDF-{name}.ttf")
