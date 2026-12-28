#!/bin/sh
# Rebuild link/index.html: Grok's page + motion layer + concept labels + painted wings + studio illustration.
# usage: build_link.sh <grok-04.html> <wings-art> <studio-art>
set -e
cd "$(dirname "$0")"
T=$(mktemp)
python3 motion.py "$1" "$T.html"
python3 link_build.py "$T.html" link/index.html
python3 - <<'P'
p='link/index.html';s=open(p,encoding='utf-8').read()
a='<div class="mono"><img src="https://globalangels.org/wp-content/uploads/2014/02/Natasha-Step-Up-Angel-1024x633.jpg" alt="Natasha Bedingfield" loading="eager" decoding="async"></div>'
assert s.count(a)==1;open(p,'w',encoding='utf-8').write(s.replace(a,'<div class="mono" aria-hidden="true">NB</div>'))
P
python3 wings_art.py "$2" link/index.html
python3 studio_art.py "$3" link/index.html
rm -f "$T" "$T.html"
