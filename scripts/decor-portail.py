# Décors des espaces (demandes du 25/12/2026) : dessins originaux à l'aquarelle (aucune image reprise), un
# thème par espace — l'élève (fournitures scolaires), les parents (maison, cartable, carnet de liaison),
# l'enseignant (tableau noir, craies, équerre, copies) et l'administration (classeurs, cachet, dossiers).
# Produit public/images/decor/<espace>/, affiché par x-decor.bandeau, x-decor.bas-de-page et les gabarits.
# Mêmes noms dans chaque dossier : haut-gauche, haut-droit, bas-gauche, bas-droit (bandeau d'accueil) et
# bas-de-page ; l'élève a en plus marge-haut et marge-bas (grands écrans).
# Relancer après une retouche : python scripts/decor-portail.py
import sys, os, colorsys, math

SORTIE = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), '..', 'public', 'images', 'decor')

def teinte(hexa, facteur):
    r, g, b = (int(hexa[i:i+2], 16) / 255 for i in (1, 3, 5))
    h, l, s = colorsys.rgb_to_hls(r, g, b)
    l = max(0, min(1, l * facteur if facteur < 1 else l + (1 - l) * (facteur - 1)))
    r, g, b = colorsys.hls_to_rgb(h, l, s)
    return '#%02x%02x%02x' % (round(r * 255), round(g * 255), round(b * 255))

COULEURS = {
    'rouge': '#e5484d', 'orange': '#f5a524', 'jaune': '#f2c94c', 'vert': '#46a758',
    'turquoise': '#12a594', 'bleu': '#3e8ed0', 'violet': '#8e4ec6', 'rose': '#e93d82',
}
BOIS = '#f1d2a3'
BOIS_FONCE = '#d9ad6f'

FILTRES = '''<defs>
  <filter id="lavis" x="-20%" y="-20%" width="140%" height="140%">
    <feTurbulence type="fractalNoise" baseFrequency="0.03" numOctaves="3" seed="7"/>
    <feDisplacementMap in="SourceGraphic" scale="18"/>
    <feGaussianBlur stdDeviation="1.2"/>
  </filter>
  <filter id="trait" x="-5%" y="-5%" width="110%" height="110%">
    <feTurbulence type="fractalNoise" baseFrequency="0.9" numOctaves="1" seed="2"/>
    <feDisplacementMap in="SourceGraphic" scale="1.6"/>
  </filter>
  <filter id="craie" x="-10%" y="-10%" width="120%" height="120%">
    <feTurbulence type="fractalNoise" baseFrequency="1.3" numOctaves="2" seed="4" result="bruit"/>
    <feColorMatrix in="bruit" type="matrix" values="0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  2.6 0 0 0 -0.55" result="grain"/>
    <feComposite in="SourceGraphic" in2="grain" operator="in" result="trace"/>
    <feDisplacementMap in="trace" in2="bruit" scale="2.4"/>
  </filter>
</defs>'''

def svg(largeur, hauteur, contenu):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {largeur} {hauteur}" width="{largeur}" height="{hauteur}">'
            f'{FILTRES}{contenu}</svg>')

def tache(cx, cy, rx, ry, couleur, opacite=0.45, rotation=0):
    """Lavis d'aquarelle : une forme irrégulière, bords déformés par le filtre."""
    d = (f'M{cx-rx},{cy} C{cx-rx},{cy-ry*1.1} {cx-rx*0.2},{cy-ry*1.2} {cx+rx*0.3},{cy-ry*0.9} '
         f'C{cx+rx*1.1},{cy-ry*0.7} {cx+rx*1.05},{cy+ry*0.2} {cx+rx*0.6},{cy+ry*0.7} '
         f'C{cx+rx*0.1},{cy+ry*1.2} {cx-rx*0.7},{cy+ry*1.05} {cx-rx},{cy} Z')
    return (f'<g filter="url(#lavis)" transform="rotate({rotation} {cx} {cy})">'
            f'<path d="{d}" fill="{couleur}" opacity="{opacite}"/>'
            f'<path d="{d}" fill="{couleur}" opacity="{opacite*0.6}" transform="translate({rx*0.25},{ry*0.15}) scale(0.7)" transform-origin="{cx} {cy}"/></g>')

def crayon(x, y, angle, nom, longueur=190, largeur=26):
    c = COULEURS[nom]
    clair, fonce, mine = teinte(c, 1.35), teinte(c, 0.78), teinte(c, 0.7)
    w, t = largeur, 46
    corps = longueur - t - 26
    feston = ' '.join(f'Q{w/6*(2*i+1):.1f} {t-5} {w/3*(i+1):.1f} {t}' for i in range(3))
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M0 {t} {feston} L{w/2} 2 Z" fill="{BOIS}" stroke="{BOIS_FONCE}" stroke-width="1"/>
  <path d="M{w/2-4.5} {15} L{w/2} 1 L{w/2+4.5} {15} Q{w/2} 18 {w/2-4.5} 15 Z" fill="{mine}"/>
  <rect x="0" y="{t-1}" width="{w*0.31:.1f}" height="{corps+1}" fill="{clair}"/>
  <rect x="{w*0.31:.1f}" y="{t-1}" width="{w*0.38:.1f}" height="{corps+1}" fill="{c}"/>
  <rect x="{w*0.69:.1f}" y="{t-1}" width="{w*0.31+0.1:.1f}" height="{corps+1}" fill="{fonce}"/>
  <path d="M0 {t} {feston} L{w} {t-1}" fill="none" stroke="{fonce}" stroke-width="0.8" opacity="0.5"/>
  <rect x="2" y="{t+6}" width="3" height="{corps-12}" rx="1.5" fill="#ffffff" opacity="0.35"/>
  <rect x="-0.5" y="{t+corps}" width="{w+1}" height="14" fill="#cfd4dc"/>
  <path d="M0 {t+corps+4.5} H{w} M0 {t+corps+9.5} H{w}" stroke="#a9b0bb" stroke-width="1.2"/>
  <rect x="0" y="{t+corps+13}" width="{w}" height="13" rx="4" fill="#f4a8b3"/>
</g>'''

def pinceau(x, y, angle, manche='#c25a3a', peinture='bleu', longueur=210):
    p = COULEURS[peinture]
    m = longueur - 70
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M6 0 C1 14 0 30 2 44 L14 44 C16 30 15 14 10 0 Z" fill="#5b3b24"/>
  <path d="M6 0 C3 8 2.5 14 3 20 L13 20 C13.5 14 13 8 10 0 Z" fill="{p}"/>
  <rect x="1" y="43" width="14" height="26" rx="2" fill="#d3d8df"/>
  <path d="M1 50 H15 M1 62 H15" stroke="#a9b0bb" stroke-width="1.2"/>
  <path d="M2 68 L14 68 L12 {68+m} Q8 {72+m} 4 {68+m} Z" fill="{manche}"/>
  <path d="M4.5 74 L5.5 {60+m}" stroke="#ffffff" stroke-width="2" opacity="0.3" stroke-linecap="round"/>
</g>'''

def palette(x, y, angle, echelle=1.0):
    contour = ('M22 84 C10 34 84 6 146 16 C206 26 232 70 206 108 C188 136 156 122 146 142 '
               'C130 168 62 164 36 138 C16 118 28 102 22 84 Z')
    trou = 'M48 112 a15 12 0 1 0 30 0 a15 12 0 1 0 -30 0 Z'
    puits = [(70, 48, 'rouge'), (112, 36, 'orange'), (154, 46, 'jaune'), (182, 78, 'vert'), (168, 110, 'bleu'), (100, 86, 'violet')]
    godets = ''.join(
        f'<ellipse cx="{px}" cy="{py}" rx="17" ry="14" fill="{COULEURS[n]}"/>'
        f'<ellipse cx="{px-5}" cy="{py-5}" rx="6" ry="4" fill="#ffffff" opacity="0.55"/>'
        for px, py, n in puits)
    return f'''<g transform="translate({x} {y}) rotate({angle}) scale({echelle})" filter="url(#trait)">
  <path d="{contour} {trou}" fill-rule="evenodd" fill="{BOIS}" stroke="{BOIS_FONCE}" stroke-width="2"/>
  <path d="M40 70 C50 40 100 22 150 28" fill="none" stroke="#ffffff" stroke-width="5" opacity="0.35" stroke-linecap="round"/>
  {godets}
</g>'''

def livre(x, y, angle, couverture, largeur=96, hauteur=132, etiquette=True):
    c = COULEURS[couverture]
    fonce = teinte(c, 0.72)
    e = (f'<rect x="{largeur*0.28}" y="{hauteur*0.22}" width="{largeur*0.56}" height="{hauteur*0.3}" rx="3" fill="#fdf8ec" opacity="0.92"/>'
         f'<path d="M{largeur*0.36} {hauteur*0.31} H{largeur*0.76} M{largeur*0.36} {hauteur*0.41} H{largeur*0.68}" stroke="{c}" stroke-width="2.5" stroke-linecap="round" opacity="0.7"/>') if etiquette else ''
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M{largeur} 6 L{largeur+14} 0 L{largeur+14} {hauteur-8} L{largeur} {hauteur-2} Z" fill="#fbf1dc"/>
  <path d="M{largeur+3} 14 V{hauteur-8} M{largeur+7} 12 V{hauteur-9} M{largeur+11} 10 V{hauteur-10}" stroke="#e7d6b3" stroke-width="1"/>
  <rect x="0" y="4" width="{largeur}" height="{hauteur}" rx="4" fill="{c}"/>
  <rect x="0" y="4" width="13" height="{hauteur}" rx="3" fill="{fonce}"/>
  <path d="M18 14 V{hauteur-6}" stroke="#ffffff" stroke-width="2" opacity="0.25"/>
  {e}
</g>'''

def livre_couche(x, y, angle, couverture, largeur=150, epaisseur=26):
    c = COULEURS[couverture]
    fonce = teinte(c, 0.72)
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <rect x="0" y="0" width="{largeur}" height="{epaisseur}" rx="4" fill="{c}"/>
  <rect x="8" y="5" width="{largeur-10}" height="{epaisseur-10}" rx="2" fill="#fbf1dc"/>
  <path d="M12 {epaisseur/2-3} H{largeur-6} M12 {epaisseur/2+3} H{largeur-6}" stroke="#e7d6b3" stroke-width="1"/>
  <rect x="0" y="0" width="{largeur}" height="5" rx="2" fill="{fonce}"/>
  <rect x="0" y="{epaisseur-5}" width="{largeur}" height="5" rx="2" fill="{fonce}"/>
</g>'''

def livre_ouvert(x, y, angle, couverture='bleu'):
    c = COULEURS[couverture]
    lignes = ''.join(f'<path d="M{18+i*0} {34+i*12} Q60 {26+i*12} 104 {32+i*12}" fill="none" stroke="#9cc3e6" stroke-width="2" stroke-linecap="round" opacity="0.8"/>' for i in range(5))
    lignes_d = ''.join(f'<path d="M118 {32+i*12} Q160 {26+i*12} 202 {34+i*12}" fill="none" stroke="#9cc3e6" stroke-width="2" stroke-linecap="round" opacity="0.8"/>' for i in range(5))
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M-6 20 Q55 0 111 18 Q167 0 228 20 L228 118 Q167 102 111 120 Q55 102 -6 118 Z" fill="{c}"/>
  <path d="M2 16 Q56 -2 111 14 L111 112 Q56 96 2 110 Z" fill="#fffdf6"/>
  <path d="M111 14 Q166 -2 220 16 L220 110 Q166 96 111 112 Z" fill="#fbf6ea"/>
  <path d="M111 14 V112" stroke="#e2d6bd" stroke-width="2"/>
  {lignes}{lignes_d}
  <path d="M150 100 Q160 120 156 138 L164 126 L172 136 Q170 116 162 100 Z" fill="{COULEURS['rouge']}"/>
</g>'''

def regle(x, y, angle, longueur=230, largeur=32):
    graduations = ''.join(
        f'<path d="M{8+i*7:.1f} 0 V{14 if i % 10 == 0 else (10 if i % 5 == 0 else 6)}" stroke="#8a6532" stroke-width="1.2"/>'
        for i in range(int((longueur - 16) / 7) + 1))
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <rect x="0" y="0" width="{longueur}" height="{largeur}" rx="3" fill="#f5d48e" stroke="#d9ae5f" stroke-width="1.5"/>
  <rect x="3" y="{largeur-9}" width="{longueur-6}" height="5" rx="2" fill="#ffffff" opacity="0.35"/>
  {graduations}
</g>'''

def gomme(x, y, angle, manchon='bleu'):
    m = COULEURS[manchon]
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M6 0 H82 L90 -9 H16 Z" fill="#f8b9c5"/>
  <path d="M6 0 H40 L48 -9 H16 Z" fill="{teinte(m, 1.3)}"/>
  <rect x="0" y="0" width="88" height="36" rx="6" fill="#f28da0"/>
  <rect x="0" y="0" width="42" height="36" rx="6" fill="{m}"/>
  <rect x="34" y="0" width="10" height="36" fill="{m}"/>
  <rect x="7" y="13" width="28" height="9" rx="2" fill="#ffffff" opacity="0.85"/>
  <rect x="50" y="5" width="32" height="5" rx="2.5" fill="#ffffff" opacity="0.35"/>
  <rect x="0" y="29" width="88" height="7" rx="3.5" fill="#000000" opacity="0.07"/>
</g>'''

def taille_crayon(x, y, angle, couleur='rouge'):
    c = COULEURS[couleur]
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M4 0 H52 L60 -8 H12 Z" fill="{teinte(c, 1.3)}"/>
  <rect x="0" y="0" width="56" height="40" rx="6" fill="{c}"/>
  <path d="M56 6 L60 -2 V32 L56 40 Z" fill="{teinte(c, 0.75)}"/>
  <circle cx="19" cy="20" r="11" fill="#3b3f47"/>
  <circle cx="19" cy="20" r="6.5" fill="#6b7280"/>
  <circle cx="19" cy="20" r="2.6" fill="{BOIS}"/>
  <rect x="33" y="5" width="18" height="30" rx="2" fill="#d6dbe2" stroke="#a9b0bb" stroke-width="1"/>
  <circle cx="42" cy="20" r="3.2" fill="#9aa1ab"/>
  <path d="M40 20 H44" stroke="#6b7280" stroke-width="1.2"/>
</g>'''

def copeau(x, y, angle, nom):
    c = COULEURS[nom]
    return f'''<g transform="translate({x} {y}) rotate({angle})" filter="url(#trait)">
  <path d="M0 0 Q6 -16 22 -10 Q12 -6 9 6 Z" fill="{BOIS}" stroke="{BOIS_FONCE}" stroke-width="0.8"/>
  <path d="M0 0 Q6 -16 22 -10" fill="none" stroke="{c}" stroke-width="2.6" stroke-linecap="round"/>
</g>'''

def etoile(cx, cy, r, nom, angle=0):
    import math
    pts = []
    for i in range(10):
        a = math.pi / 2 + i * math.pi / 5 + math.radians(angle)
        rr = r if i % 2 == 0 else r * 0.45
        pts.append(f'{cx + rr * math.cos(a):.1f},{cy - rr * math.sin(a):.1f}')
    return f'<polygon points="{" ".join(pts)}" fill="{COULEURS[nom]}" opacity="0.9"/>'


def groupe(x, y, angle, contenu, echelle=1.0):
    return f'<g transform="translate({x} {y}) rotate({angle}) scale({echelle})" filter="url(#trait)">{contenu}</g>'

# --------------------------------------------------------------- Parents : maison, cartable, carnet de liaison

def coeur(cx, cy, r, nom, opacite=0.95):
    c = COULEURS.get(nom, nom)
    return (f'<path d="M{cx} {cy+r*0.95} C{cx-r*1.7} {cy-r*0.15} {cx-r*0.95} {cy-r*1.45} {cx} {cy-r*0.45} '
            f'C{cx+r*0.95} {cy-r*1.45} {cx+r*1.7} {cy-r*0.15} {cx} {cy+r*0.95} Z" fill="{c}" opacity="{opacite}"/>')

def soleil(cx, cy, r):
    rayons = ''.join(
        f'<path d="M{cx+math.cos(a)*(r+7):.1f} {cy+math.sin(a)*(r+7):.1f} L{cx+math.cos(a)*(r+19):.1f} {cy+math.sin(a)*(r+19):.1f}" '
        f'stroke="#f5a524" stroke-width="5" stroke-linecap="round"/>' for a in [i * math.pi / 6 for i in range(12)])
    return (f'<g filter="url(#trait)">{rayons}<circle cx="{cx}" cy="{cy}" r="{r}" fill="#f2c94c"/>'
            f'<circle cx="{cx-r*0.3:.1f}" cy="{cy-r*0.3:.1f}" r="{r*0.35:.1f}" fill="#ffffff" opacity="0.35"/></g>')

def maison(x, y, angle=0, echelle=1.0):
    toit, toit_f = '#d9653b', '#b54a2a'
    tuiles = ''.join(
        f'<path d="M{100-(yy-14)/78*92+8:.1f} {yy} H{100+(yy-14)/78*92-8:.1f}" stroke="{toit_f}" stroke-width="2" opacity="0.45"/>'
        for yy in (40, 58, 76))
    fleurs = ''.join(
        f'<circle cx="{fx}" cy="{fy}" r="5" fill="{COULEURS[n]}"/><circle cx="{fx}" cy="{fy}" r="1.8" fill="#f2c94c"/>'
        for fx, fy, n in ((34, 182, 'rose'), (46, 186, 'rouge'), (154, 184, 'violet'), (166, 180, 'rose')))
    return groupe(x, y, angle, f'''
  <path d="M142 60 V22 H162 V60 Z" fill="#b5523a"/>
  <path d="M152 16 Q146 6 156 0 Q166 -6 160 -14" fill="none" stroke="#c9ced6" stroke-width="4" stroke-linecap="round" opacity="0.8"/>
  <rect x="26" y="86" width="148" height="102" rx="4" fill="#fdf1dc" stroke="#ecd3a8" stroke-width="2"/>
  <path d="M8 92 L100 14 L192 92 Z" fill="{toit}"/>
  <path d="M8 92 L100 14 L192 92" fill="none" stroke="{toit_f}" stroke-width="8" stroke-linejoin="round" stroke-linecap="round"/>
  {tuiles}
  <path d="M84 188 V142 Q100 124 116 142 V188 Z" fill="#3e8ed0"/>
  <circle cx="110" cy="166" r="2.6" fill="#f2c94c"/>
  {coeur(100, 152, 7, '#ffffff', 0.9)}
  <rect x="40" y="108" width="32" height="30" rx="3" fill="#a9d1f2" stroke="#ffffff" stroke-width="3"/>
  <path d="M56 108 V138 M40 123 H72" stroke="#ffffff" stroke-width="2.5"/>
  <rect x="128" y="108" width="32" height="30" rx="3" fill="#a9d1f2" stroke="#ffffff" stroke-width="3"/>
  <path d="M144 108 V138 M128 123 H160" stroke="#ffffff" stroke-width="2.5"/>
  <path d="M36 142 H76 M124 142 H164" stroke="#46a758" stroke-width="6" stroke-linecap="round"/>
  <path d="M4 190 Q100 178 196 190" fill="none" stroke="#46a758" stroke-width="5" stroke-linecap="round"/>
  {fleurs}''', echelle)

def cartable(x, y, angle, nom='bleu', echelle=1.0):
    c = COULEURS[nom]
    clair, fonce = teinte(c, 1.3), teinte(c, 0.72)
    return groupe(x, y, angle, f'''
  <path d="M52 26 Q75 -4 98 26" fill="none" stroke="{fonce}" stroke-width="9" stroke-linecap="round"/>
  <rect x="8" y="22" width="134" height="124" rx="20" fill="{c}"/>
  <path d="M8 46 Q8 22 32 22 H118 Q142 22 142 46 V86 Q75 104 8 86 Z" fill="{clair}"/>
  <path d="M17 48 Q17 31 34 31 H116 Q133 31 133 48 V79 Q75 95 17 79 Z" fill="none" stroke="#ffffff" stroke-width="2" stroke-dasharray="5 5" opacity="0.75"/>
  <rect x="38" y="80" width="16" height="26" rx="3" fill="#f2c94c" stroke="#d9a520" stroke-width="1.5"/>
  <rect x="96" y="80" width="16" height="26" rx="3" fill="#f2c94c" stroke="#d9a520" stroke-width="1.5"/>
  <rect x="30" y="110" width="90" height="28" rx="9" fill="{fonce}"/>
  <path d="M40 118 H110" stroke="#ffffff" stroke-width="2" opacity="0.3"/>''', echelle)

def bulletin(x, y, angle, nom='bleu'):
    c = COULEURS[nom]
    lignes = ''.join(
        f'<path d="M16 {54+i*14} H{58+(i*13)%16}" stroke="#c9cfd8" stroke-width="3" stroke-linecap="round"/>'
        f'<path d="M82 {54+i*14} H100" stroke="{c}" stroke-width="3" stroke-linecap="round" opacity="0.8"/>' for i in range(5))
    return groupe(x, y, angle, f'''
  <path d="M0 0 H96 L120 24 V150 H0 Z" fill="#fffdf6" stroke="#e2d6bd" stroke-width="2"/>
  <path d="M96 0 V24 H120" fill="#efe6d2" stroke="#e2d6bd" stroke-width="2"/>
  <rect x="12" y="14" width="72" height="22" rx="3" fill="{c}" opacity="0.85"/>
  <path d="M20 25 H70" stroke="#ffffff" stroke-width="3" stroke-linecap="round" opacity="0.8"/>
  {lignes}
  <circle cx="92" cy="128" r="15" fill="none" stroke="#e5484d" stroke-width="3"/>
  {etoile(92, 128, 9, 'rouge')}
  <path d="M14 128 L22 136 L38 118" fill="none" stroke="#46a758" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>''')

def calendrier(x, y, angle, nom='rouge', entoure=(3, 1)):
    c = COULEURS[nom]
    cases = ''.join(f'<rect x="{14+col*25}" y="{52+ligne*21}" width="19" height="15" rx="2" fill="#eef1f5"/>'
                    for ligne in range(4) for col in range(5))
    ox, oy = 14 + entoure[0] * 25 + 9.5, 52 + entoure[1] * 21 + 7.5
    return groupe(x, y, angle, f'''
  <rect x="0" y="10" width="150" height="134" rx="8" fill="#ffffff" stroke="#dfe3ea" stroke-width="2"/>
  <path d="M0 18 Q0 10 8 10 H142 Q150 10 150 18 V42 H0 Z" fill="{c}"/>
  <path d="M20 27 H70" stroke="#ffffff" stroke-width="4" stroke-linecap="round" opacity="0.8"/>
  <rect x="32" y="0" width="9" height="22" rx="4.5" fill="#6b7280"/>
  <rect x="108" y="0" width="9" height="22" rx="4.5" fill="#6b7280"/>
  {cases}
  <ellipse cx="{ox}" cy="{oy}" rx="17" ry="13" fill="none" stroke="#e5484d" stroke-width="3" transform="rotate(-8 {ox} {oy})"/>''')

def enveloppe(x, y, angle, nom='orange'):
    c = COULEURS[nom]
    clair, bord = teinte(c, 1.6), teinte(c, 0.85)
    return groupe(x, y, angle, f'''
  <rect x="0" y="0" width="140" height="92" rx="6" fill="{clair}" stroke="{bord}" stroke-width="2"/>
  <path d="M3 88 L56 46 M137 88 L84 46" stroke="{bord}" stroke-width="2" opacity="0.6"/>
  <path d="M3 4 L70 56 L137 4 Z" fill="{teinte(c, 1.35)}" stroke="{bord}" stroke-width="2" stroke-linejoin="round"/>
  {coeur(70, 52, 11, 'rouge')}''')

def telephone(x, y, angle, echelle=1.0):
    return groupe(x, y, angle, '''
  <rect x="0" y="0" width="84" height="150" rx="14" fill="#2b2f36"/>
  <rect x="6" y="14" width="72" height="120" rx="6" fill="#eef5fb"/>
  <rect x="32" y="5" width="20" height="4" rx="2" fill="#4b5160"/>
  <path d="M12 24 H50 Q56 24 56 30 V40 Q56 46 50 46 H20 L12 52 Z" fill="#dfe3ea"/>
  <path d="M18 31 H46 M18 38 H36" stroke="#9aa1ab" stroke-width="2.5" stroke-linecap="round"/>
  <path d="M72 58 H34 Q28 58 28 64 V74 Q28 80 34 80 H64 L72 86 Z" fill="#3e8ed0"/>
  <path d="M35 65 H64 M35 72 H54" stroke="#ffffff" stroke-width="2.5" stroke-linecap="round"/>
  <path d="M12 94 H44 Q50 94 50 100 V106 Q50 112 44 112 H20 L12 118 Z" fill="#dfe3ea"/>
  <circle cx="24" cy="103" r="2.6" fill="#6b7280"/><circle cx="32" cy="103" r="2.6" fill="#6b7280"/><circle cx="40" cy="103" r="2.6" fill="#6b7280"/>
  <rect x="34" y="140" width="16" height="4" rx="2" fill="#4b5160"/>
  <circle cx="80" cy="6" r="11" fill="#e5484d"/>
  <path d="M80 1 V7 M80 10.5 V11" stroke="#ffffff" stroke-width="2.6" stroke-linecap="round"/>''', echelle)

def bulle(x, y, angle, nom='vert', largeur=74, hauteur=46):
    c = COULEURS[nom]
    w, h = largeur, hauteur
    points = ''.join(f'<circle cx="{w/2+dx}" cy="{h/2}" r="4" fill="#ffffff"/>' for dx in (-14, 0, 14))
    return groupe(x, y, angle, f'''
  <path d="M12 0 H{w-12} Q{w} 0 {w} 12 V{h-12} Q{w} {h} {w-12} {h} H30 L14 {h+14} L17 {h} H12 Q0 {h} 0 {h-12} V12 Q0 0 12 0 Z" fill="{c}"/>
  {points}''')

def carnet(x, y, angle, nom='vert', largeur=112, hauteur=140):
    c = COULEURS[nom]
    fonce = teinte(c, 0.74)
    spirale = ''.join(f'<ellipse cx="{16+i*13.5}" cy="9" rx="4" ry="8" fill="none" stroke="#8b929c" stroke-width="2.6"/>' for i in range(int((largeur - 20) / 13.5)))
    return groupe(x, y, angle, f'''
  <rect x="4" y="8" width="{largeur}" height="{hauteur}" rx="6" fill="#fbf1dc"/>
  <rect x="0" y="4" width="{largeur}" height="{hauteur}" rx="6" fill="{c}"/>
  <rect x="{largeur-18}" y="4" width="7" height="{hauteur}" fill="{fonce}"/>
  <rect x="16" y="40" width="{largeur-44}" height="40" rx="4" fill="#fffdf6"/>
  <path d="M24 53 H{largeur-38} M24 66 H{largeur-50}" stroke="{c}" stroke-width="3" stroke-linecap="round" opacity="0.75"/>
  {coeur(36, hauteur-30, 9, '#ffffff', 0.85)}
  {spirale}''')

# ---------------------------------------------------------- Enseignant : tableau noir, craies, équerre, copies

CRAIE = {'blanc': '#f4f1e8', 'jaune': '#f7df7e', 'rose': '#f6b3c8', 'bleu': '#b6d6f2', 'vert': '#bfe6c5'}

def craie(x, y, angle, nom='blanc', longueur=64, epaisseur=13):
    c = CRAIE[nom]
    return groupe(x, y, angle, f'''
  <rect x="0" y="0" width="{longueur}" height="{epaisseur}" rx="{epaisseur/2}" fill="{c}"/>
  <rect x="4" y="2.5" width="{longueur-12}" height="3" rx="1.5" fill="#ffffff" opacity="0.6"/>
  <rect x="1" y="{epaisseur-4}" width="{longueur-2}" height="4" rx="2" fill="#000000" opacity="0.09"/>
  <ellipse cx="{longueur-3}" cy="{epaisseur/2}" rx="3" ry="{epaisseur/2-1}" fill="#ffffff" opacity="0.55"/>''')

def brosse(x, y, angle, echelle=1.0):
    return groupe(x, y, angle, f'''
  <rect x="0" y="0" width="140" height="30" rx="8" fill="{BOIS}" stroke="{BOIS_FONCE}" stroke-width="2"/>
  <path d="M14 10 Q50 5 90 11 T130 9 M18 20 Q60 15 100 21 T128 19" fill="none" stroke="{BOIS_FONCE}" stroke-width="1.5" opacity="0.6"/>
  <rect x="4" y="28" width="132" height="20" rx="4" fill="#4b5563"/>
  <rect x="4" y="40" width="132" height="8" rx="3" fill="#eceef1" opacity="0.6"/>''', echelle)

def equerre(x, y, angle, largeur=170, hauteur=130, couleur='#f0c987', bord='#c99a55'):
    w, h, k = largeur, hauteur, 24
    L = math.hypot(w, h)
    y_haut = (h * k + k * L) / w
    x_droite = (w * (h - k) - k * L) / h
    graduations = ''.join(
        f'<path d="M{k/2+6+i*9:.1f} {h} V{h-(10 if i % 5 == 0 else 6)}" stroke="#8a6532" stroke-width="1.2"/>'
        for i in range(int((w - 40) / 9)))
    graduations += ''.join(
        f'<path d="M0 {h-k/2-6-i*9:.1f} H{10 if i % 5 == 0 else 6}" stroke="#8a6532" stroke-width="1.2"/>'
        for i in range(int((h - 40) / 9)))
    return groupe(x, y, angle, f'''
  <path d="M0 0 L0 {h} L{w} {h} Z M{k} {y_haut:.1f} L{x_droite:.1f} {h-k} L{k} {h-k} Z" fill-rule="evenodd" fill="{couleur}" stroke="{bord}" stroke-width="2" stroke-linejoin="round"/>
  <path d="M5 {h*0.25:.1f} L5 {h-5}" stroke="#ffffff" stroke-width="2.5" opacity="0.35" stroke-linecap="round"/>
  {graduations}''')

def rapporteur(x, y, angle, rayon=90):
    R = rayon
    r = R * 0.36
    traits = ''
    for deg in range(0, 181, 10):
        a = math.radians(deg)
        longueur = R * (0.17 if deg % 30 == 0 else 0.09)
        x1, y1 = R - math.cos(a) * (R - 3), R - math.sin(a) * (R - 3)
        x2, y2 = R - math.cos(a) * (R - 3 - longueur), R - math.sin(a) * (R - 3 - longueur)
        traits += f'<path d="M{x1:.1f} {y1:.1f} L{x2:.1f} {y2:.1f}" stroke="#2b6aa3" stroke-width="1.5"/>'
    return groupe(x, y, angle, f'''
  <path d="M0 {R} A{R} {R} 0 0 1 {2*R} {R} Z M{R-r:.1f} {R} A{r:.1f} {r:.1f} 0 0 1 {R+r:.1f} {R} Z" fill-rule="evenodd" fill="#cfe5f7" fill-opacity="0.92" stroke="#3e8ed0" stroke-width="2"/>
  <path d="M{R*0.35:.1f} {R*0.55:.1f} A{R*0.8:.1f} {R*0.8:.1f} 0 0 1 {R*1.2:.1f} {R*0.2:.1f}" fill="none" stroke="#ffffff" stroke-width="3" opacity="0.5" stroke-linecap="round"/>
  {traits}
  <path d="M{R} {R-6} V{R}" stroke="#2b6aa3" stroke-width="2"/>''')

def compas(x, y, angle, ouverture=24, longueur=130):
    return groupe(x, y, angle, f'''
  <g transform="rotate({ouverture})"><rect x="-4" y="6" width="8" height="{longueur}" rx="3" fill="#aeb5bf"/>
    <path d="M-1.5 {longueur+5} L0 {longueur+18} L1.5 {longueur+5} Z" fill="#4b5160"/></g>
  <g transform="rotate({-ouverture})"><rect x="-4" y="6" width="8" height="{longueur-26}" rx="3" fill="#aeb5bf"/>
    <rect x="-5" y="{longueur-24}" width="10" height="22" rx="2" fill="{COULEURS['jaune']}"/>
    <path d="M-5 {longueur-2} L0 {longueur+12} L5 {longueur-2} Z" fill="{BOIS}"/>
    <path d="M-1.6 {longueur+7} L0 {longueur+12} L1.6 {longueur+7} Z" fill="#3b3f47"/></g>
  <rect x="-3" y="-26" width="6" height="22" rx="3" fill="#6b7280"/>
  <circle cx="0" cy="2" r="9" fill="#6b7280"/><circle cx="0" cy="2" r="3.5" fill="#d6dbe2"/>''')

def ecriture(x, y, angle, chemins, couleur='#f4f1e8', epaisseur=4.5, echelle=1.0):
    """Trait de craie : chemins tracés à la main, grain et bords irréguliers (filtre « craie »)."""
    return (f'<g transform="translate({x} {y}) rotate({angle}) scale({echelle})" filter="url(#craie)">'
            f'<path d="{chemins}" fill="none" stroke="{couleur}" stroke-width="{epaisseur/echelle:.2f}" stroke-linecap="round" stroke-linejoin="round"/></g>')

# Lettres et chiffres à la craie (hauteur 40, minuscules de 8 à 32) : tracé et avance horizontale.
GLYPHES = {
    'A': ('M0 40 L12 0 L24 40 M5 25 H19', 32), 'B': ('M0 0 V40 M0 0 H10 Q20 0 20 10 Q20 20 10 20 H0 M10 20 Q22 20 22 30 Q22 40 10 40 H0', 32),
    'C': ('M22 6 Q16 0 11 0 Q0 0 0 20 Q0 40 11 40 Q17 40 22 34', 30),
    '1': ('M3 9 L11 0 V40', 22), '2': ('M1 9 Q2 0 11 0 Q21 0 21 10 Q21 19 1 40 H22', 30), '3': ('M1 5 Q8 -1 15 2 Q22 6 19 14 Q16 20 9 20 Q22 21 21 31 Q19 41 8 40 Q3 40 0 36', 28),
    'a': ('M18 14 Q16 8 10 8 Q2 8 2 20 Q2 32 10 32 Q18 32 18 22 M18 9 V32', 24), 'b': ('M2 0 V32 M2 20 Q2 8 10 8 Q18 8 18 20 Q18 32 10 32 Q2 32 2 22', 24),
    'c': ('M18 12 Q15 8 10 8 Q2 8 2 20 Q2 32 10 32 Q15 32 18 28', 22), '²': ('M0 4 Q0 0 4 0 Q8 0 8 4 Q8 7 0 13 H9', 16),
    '+': ('M0 20 H20 M10 10 V30', 30), '=': ('M0 16 H20 M0 25 H20', 30), ' ': ('', 12),
}

def texte_craie(texte):
    """Chemin d'un mot écrit à la craie : chaque glyphe décalé de l'avance des précédents."""
    import re
    morceaux, decalage = [], 0
    for lettre in texte:
        trace, avance = GLYPHES[lettre]
        if trace:
            sortie, commande, index = [], None, 0
            for jeton in re.findall(r'[A-Za-z]|-?\d+(?:\.\d+)?', trace):
                if jeton.isalpha():
                    commande, index = jeton, 0
                    sortie.append(jeton)
                    continue
                valeur = float(jeton)
                if commande == 'H' or (commande in 'MLQT' and index % 2 == 0):
                    valeur += decalage
                sortie.append(f'{valeur:g}')
                index += 1
            morceaux.append(' '.join(sortie))
        decalage += avance
    return ' '.join(morceaux)

def etoile_craie(r):
    """Contour d'étoile tracé à la craie, centré sur l'origine."""
    points = []
    for i in range(10):
        angle = math.pi / 2 + i * math.pi / 5
        rr = r if i % 2 == 0 else r * 0.45
        points.append(f'{rr * math.cos(angle):.1f} {-rr * math.sin(angle):.1f}')
    return 'M' + ' L'.join(points) + ' Z'

def copies(x, y, angle, echelle=1.0):
    lignes = ''.join(f'<path d="M14 {30+i*14} H106" stroke="#bcd6ee" stroke-width="1.5"/>' for i in range(8))
    ecrit = ''.join(
        f'<path d="M30 {33+i*14} ' + ' '.join('q3 -4 6 0 t6 0' for _ in range(3 + (i * 5) % 6)) + '" fill="none" stroke="#5b6472" stroke-width="1.6" stroke-linecap="round"/>'
        for i in range(7))

    def feuille(dx, dy, a, extra=''):
        return (f'<g transform="translate({dx} {dy}) rotate({a} 60 75)"><rect x="0" y="0" width="120" height="150" rx="3" fill="#fffdf6" stroke="#e2d6bd" stroke-width="1.5"/>'
                f'{extra}</g>')
    dessus = (f'{lignes}<path d="M24 8 V142" stroke="#f3a3a8" stroke-width="1.5"/>{ecrit}'
              '<path d="M100 34 L104 39 L112 28 M100 62 L104 67 L112 56 M100 90 L104 95 L112 84" fill="none" stroke="#e5484d" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
              '<ellipse cx="94" cy="128" rx="16" ry="11" fill="none" stroke="#e5484d" stroke-width="2.6" transform="rotate(-10 94 128)"/>'
              '<path d="M86 131 Q92 120 98 128 T104 124" fill="none" stroke="#e5484d" stroke-width="2.4" stroke-linecap="round"/>')
    return groupe(x, y, angle, feuille(10, 8, 5) + feuille(4, 4, -3) + feuille(0, 0, 0, dessus), echelle)

def stylo(x, y, angle, nom='rouge', longueur=150):
    c = COULEURS[nom]
    return groupe(x, y, angle, f'''
  <path d="M5.5 18 L8 0 L10.5 18 Z" fill="#9aa1ab"/>
  <path d="M7.2 4 L8 0 L8.8 4 Z" fill="{c}"/>
  <rect x="2.5" y="16" width="11" height="22" rx="3" fill="#2b2f36"/>
  <rect x="1" y="36" width="14" height="{longueur-36}" rx="5" fill="{c}"/>
  <rect x="3.5" y="42" width="3" height="{longueur-56}" rx="1.5" fill="#ffffff" opacity="0.35"/>
  <rect x="11" y="{longueur-62}" width="5" height="50" rx="2.5" fill="{teinte(c, 0.7)}"/>''')

# -------------------------------------------------------------- Administration : classeurs, cachet, dossiers

def classeur(x, y, angle, nom, largeur=48, hauteur=160):
    c = COULEURS[nom]
    fonce = teinte(c, 0.72)
    return groupe(x, y, angle, f'''
  <rect x="0" y="0" width="{largeur}" height="{hauteur}" rx="4" fill="{c}"/>
  <rect x="0" y="0" width="6" height="{hauteur}" rx="3" fill="{fonce}"/>
  <rect x="{largeur-6}" y="0" width="6" height="{hauteur}" rx="3" fill="{fonce}"/>
  <rect x="9" y="18" width="{largeur-18}" height="52" rx="3" fill="#fffdf6"/>
  <path d="M15 32 H{largeur-15} M15 44 H{largeur-19} M15 56 H{largeur-17}" stroke="{c}" stroke-width="3" stroke-linecap="round" opacity="0.7"/>
  <circle cx="{largeur/2}" cy="{hauteur-30}" r="9" fill="{fonce}" stroke="#ffffff" stroke-width="3" opacity="0.9"/>''')

def dossier(x, y, angle, nom, largeur=170, hauteur=112, feuilles=True):
    c = COULEURS[nom]
    clair, fonce = teinte(c, 1.25), teinte(c, 0.8)
    papier = (f'<rect x="12" y="8" width="{largeur-30}" height="{hauteur-20}" rx="2" fill="#ffffff" stroke="#e2e5ea" stroke-width="1.5" transform="rotate(-3 {largeur/2} {hauteur/2})"/>'
              f'<rect x="20" y="4" width="{largeur-34}" height="{hauteur-20}" rx="2" fill="#fffdf6" stroke="#e2e5ea" stroke-width="1.5" transform="rotate(2 {largeur/2} {hauteur/2})"/>') if feuilles else ''
    return groupe(x, y, angle, f'''
  <path d="M0 10 Q0 4 6 4 H48 L58 14 H{largeur-6} Q{largeur} 14 {largeur} 20 V{hauteur} H0 Z" fill="{fonce}"/>
  {papier}
  <path d="M0 30 H{largeur} V{hauteur-4} Q{largeur} {hauteur} {largeur-4} {hauteur} H4 Q0 {hauteur} 0 {hauteur-4} Z" fill="{c}"/>
  <path d="M0 30 H{largeur}" stroke="{clair}" stroke-width="3"/>
  <rect x="{largeur/2-32}" y="{min(52, hauteur-34)}" width="64" height="22" rx="3" fill="#fffdf6" opacity="0.92"/>
  <path d="M{largeur/2-22} {min(52, hauteur-34)+11} H{largeur/2+22}" stroke="{c}" stroke-width="3" stroke-linecap="round" opacity="0.7"/>''')

def tampon(x, y, angle, nom='violet', echelle=1.0):
    c = COULEURS[nom]
    return groupe(x, y, angle, f'''
  <circle cx="40" cy="16" r="16" fill="{BOIS_FONCE}"/>
  <circle cx="35" cy="11" r="5" fill="#ffffff" opacity="0.3"/>
  <path d="M33 28 H47 L50 64 H30 Z" fill="{BOIS}" stroke="{BOIS_FONCE}" stroke-width="1.5"/>
  <rect x="6" y="62" width="68" height="18" rx="4" fill="{BOIS_FONCE}"/>
  <rect x="10" y="80" width="60" height="9" rx="2" fill="{teinte(c, 0.6)}"/>''', echelle)

def cachet(cx, cy, r, nom='violet', angle=-12):
    c = COULEURS[nom]
    tirets = ''.join(
        f'<path d="M{cx+math.cos(a)*(r*0.66):.1f} {cy+math.sin(a)*(r*0.66):.1f} L{cx+math.cos(a)*(r*0.84):.1f} {cy+math.sin(a)*(r*0.84):.1f}" stroke="{c}" stroke-width="3" stroke-linecap="round"/>'
        for a in [math.radians(i * 15) for i in range(24) if i % 6 != 0])
    return (f'<g transform="rotate({angle} {cx} {cy})" opacity="0.75" filter="url(#craie)">'
            f'<circle cx="{cx}" cy="{cy}" r="{r}" fill="none" stroke="{c}" stroke-width="4"/>'
            f'<circle cx="{cx}" cy="{cy}" r="{r*0.5:.1f}" fill="none" stroke="{c}" stroke-width="2.5"/>'
            f'{tirets}{etoile(cx, cy, r*0.32, nom)}</g>')

def calculatrice(x, y, angle, echelle=1.0):
    touches = ''.join(
        f'<rect x="{12+col*19}" y="{52+ligne*17}" width="14" height="12" rx="3" fill="{"#f5a524" if (col, ligne) == (3, 3) else "#e5e7eb"}"/>'
        for ligne in range(4) for col in range(4))
    return groupe(x, y, angle, f'''
  <rect x="0" y="0" width="94" height="128" rx="10" fill="#3b4250"/>
  <rect x="3" y="3" width="88" height="6" rx="3" fill="#ffffff" opacity="0.12"/>
  <rect x="10" y="12" width="74" height="28" rx="4" fill="#cfe3c8"/>
  <path d="M48 20 V32 M56 20 H64 V26 H56 V32 H64 M70 20 V32 H78 V20 Z" fill="none" stroke="#3b4a3a" stroke-width="2.4" stroke-linejoin="round"/>
  {touches}''', echelle)

def trombone(x, y, angle, nom='bleu'):
    c = COULEURS[nom]
    return groupe(x, y, angle, f'<path d="M10 34 V10 a6 6 0 0 1 12 0 V44 a10 10 0 0 1 -20 0 V14" fill="none" stroke="{c}" stroke-width="3.2" stroke-linecap="round"/>')

def horloge(cx, cy, r):
    traits = ''.join(
        f'<path d="M{cx+math.cos(a)*(r-6):.1f} {cy+math.sin(a)*(r-6):.1f} L{cx+math.cos(a)*(r-(13 if i % 3 == 0 else 9)):.1f} {cy+math.sin(a)*(r-(13 if i % 3 == 0 else 9)):.1f}" stroke="#4b5160" stroke-width="{2.6 if i % 3 == 0 else 1.6}" stroke-linecap="round"/>'
        for i, a in enumerate([j * math.pi / 6 for j in range(12)]))
    return (f'<g filter="url(#trait)"><circle cx="{cx}" cy="{cy}" r="{r}" fill="#ffffff" stroke="{COULEURS["turquoise"]}" stroke-width="7"/>{traits}'
            f'<path d="M{cx} {cy} L{cx} {cy-r*0.55:.1f} M{cx} {cy} L{cx+r*0.42:.1f} {cy+r*0.12:.1f}" stroke="#2b2f36" stroke-width="4" stroke-linecap="round"/>'
            f'<circle cx="{cx}" cy="{cy}" r="4" fill="#e5484d"/></g>')

def pot_crayons(x, y, nom='turquoise'):
    c = COULEURS[nom]
    contenu = (crayon(x+12, y-62, -10, 'rouge', 130, 18) + crayon(x+36, y-80, 2, 'jaune', 150, 18)
               + stylo(x+58, y-66, 12, 'bleu', 130))
    return contenu + groupe(x, y, 0, f'''
  <path d="M0 0 H86 L80 76 Q43 84 6 76 Z" fill="{c}"/>
  <ellipse cx="43" cy="0" rx="43" ry="8" fill="{teinte(c, 0.7)}"/>
  <path d="M12 12 L16 66" stroke="#ffffff" stroke-width="4" opacity="0.3" stroke-linecap="round"/>''')

# ------------------------------------------------------------------------------------------ Compositions

ELEVE = {
    # Coin en haut à gauche : palette, pinceau, deux crayons, une étoile.
    'haut-gauche': svg(360, 270, ''.join([
        tache(110, 130, 120, 70, '#f6a7c0', 0.42, -12),
        tache(270, 90, 70, 44, '#a9d1f2', 0.35, 10),
        palette(18, 58, -8, 1.05),
        crayon(214, 150, 232, 'jaune', 170),
        crayon(236, 172, 240, 'bleu', 146),
        pinceau(40, 20, -52, '#c25a3a', 'rouge', 230),
        etoile(312, 212, 14, 'bleu', 8),
        etoile(276, 248, 8, 'orange', -10),
    ])),
    # Livre ouvert, en haut à droite.
    'haut-droit': svg(280, 190, ''.join([
        tache(150, 100, 120, 60, '#f6a7c0', 0.32, 6),
        livre_ouvert(30, 40, -8, 'bleu'),
        etoile(30, 40, 11, 'orange', 0),
        etoile(258, 150, 9, 'violet', 14),
    ])),
    # Rangée de crayons debout, pour le bas du bandeau.
    'bas-gauche': svg(300, 230, ''.join(
        [tache(150, 170, 140, 50, '#fde3a7', 0.40, 0)] +
        [crayon(14 + i * 40, 30 + d, a, n, 200) for i, (n, d, a) in enumerate(
            [('rouge', 20, -6), ('orange', 0, -2), ('jaune', 34, 2), ('vert', 8, 4), ('bleu', 28, -3), ('violet', 4, 6), ('rose', 40, 3)])]
    )),
    # Coin en bas à droite : livres, règle, crayons, pinceau, étoiles.
    'bas-droit': svg(340, 300, ''.join([
        tache(200, 190, 130, 80, '#a9d1f2', 0.40, 8),
        tache(110, 250, 70, 40, '#f6a7c0', 0.35, -6),
        regle(40, 150, -32, 230),
        livre_couche(150, 238, -4, 'bleu', 170, 28),
        livre(190, 70, 12, 'rouge', 96, 140),
        crayon(58, 150, -24, 'orange', 200),
        crayon(100, 176, -12, 'vert', 190),
        pinceau(330, 120, 28, '#3e6ea8', 'jaune', 200),
        etoile(60, 70, 13, 'vert', 12),
        etoile(32, 112, 8, 'rose', -8),
    ])),
    # Bas de chaque page (demande du 25/12/2026) : petits crayons, pile de livres, gomme, taille-crayon.
    'bas-de-page': svg(600, 160, ''.join([
        tache(300, 122, 270, 30, '#fde3a7', 0.40, 0),
        tache(130, 112, 110, 28, '#f6a7c0', 0.30, -3),
        tache(470, 116, 110, 26, '#a9d1f2', 0.32, 2),
        livre_couche(40, 132, 0, 'vert', 150, 24),
        livre_couche(52, 108, -2, 'orange', 132, 24),
        livre_couche(46, 86, 2, 'bleu', 140, 22),
        crayon(186, 22, -22, 'rouge', 140, 20),
        crayon(400, 104, 90, 'jaune', 118, 20),
        crayon(426, 128, 90, 'bleu', 134, 20),
        crayon(226, 46, -8, 'vert', 112, 18),
        gomme(436, 116, -6),
        taille_crayon(518, 116, 4, 'violet'),
        copeau(500, 152, -10, 'rouge'),
        copeau(560, 156, 16, 'vert'),
        etoile(28, 60, 9, 'rose', 6),
        etoile(300, 40, 11, 'violet', -6),
        etoile(486, 60, 12, 'bleu', 10),
    ])),
    # Marge des grands écrans, en haut : crayons qui pendent, pointe en bas.
    'marge-haut': svg(240, 230, ''.join(
        [tache(120, 150, 110, 46, '#a9d1f2', 0.32, 0)] +
        [crayon(14 + i * 42 + 13, 150 + d, 180 + a, n, 210) for i, (n, d, a) in enumerate(
            [('vert', 30, 3), ('rose', 0, -2), ('orange', 44, 2), ('bleu', 12, -4), ('violet', 36, 1)])] +
        [etoile(36, 216, 10, 'orange', 6), etoile(214, 206, 8, 'vert', -8)]
    )),
    # Marge des grands écrans, en bas : pile de livres, règle, pinceau, étoiles.
    'marge-bas': svg(300, 260, ''.join([
        tache(160, 190, 130, 60, '#f6a7c0', 0.34, -4),
        regle(70, 120, -58, 200),
        pinceau(250, 40, 18, '#2f8f6f', 'violet', 200),
        livre_couche(40, 236, 0, 'vert', 190, 26),
        livre_couche(56, 210, -3, 'violet', 168, 26),
        livre_couche(48, 184, 2, 'orange', 176, 26),
        etoile(40, 120, 12, 'bleu', 10),
        etoile(266, 170, 9, 'rouge', -6),
    ])),
}

FAMILLE = {
    # La maison : le portail relie la famille et l'école.
    'haut-gauche': svg(360, 270, ''.join([
        tache(130, 160, 130, 80, '#f9c6a0', 0.45, -8),
        tache(290, 70, 60, 40, '#bfe3c6', 0.45, 10),
        soleil(300, 64, 24),
        maison(34, 52, -4, 1.0),
        coeur(272, 180, 14, 'rose'),
        coeur(304, 214, 9, 'rouge'),
    ])),
    # Le calendrier (rendez-vous, emploi du temps) et une lettre de l'école.
    'haut-droit': svg(280, 190, ''.join([
        tache(150, 100, 120, 60, '#bfe3c6', 0.40, 6),
        calendrier(24, 16, -6, 'vert', (1, 1)),
        enveloppe(122, 84, -4, 'orange'),
    ])),
    # Le téléphone : messages et nouvelles de l'école (le bas du bandeau coupe vers y = 130).
    'bas-gauche': svg(300, 230, ''.join([
        tache(150, 100, 130, 50, '#f9c6a0', 0.40, 0),
        telephone(116, 12, -8, 0.8),
        bulle(30, 40, -6, 'vert'),
        bulle(200, 18, 8, 'orange', 64, 40),
        coeur(232, 100, 12, 'rose'),
    ])),
    # Le cartable et le bulletin de l'enfant.
    'bas-droit': svg(340, 300, ''.join([
        tache(190, 200, 130, 80, '#bfe3c6', 0.42, 8),
        tache(100, 250, 70, 40, '#f9c6a0', 0.40, -6),
        bulletin(56, 96, -12, 'bleu'),
        cartable(150, 120, 6, 'rouge', 1.05),
        crayon(40, 230, -70, 'vert', 150, 20),
        coeur(70, 70, 12, 'rose'),
    ])),
    # Bas de chaque page : cartable, carnet de liaison, lettre, téléphone et cœurs.
    'bas-de-page': svg(600, 160, ''.join([
        tache(300, 124, 270, 30, '#f9c6a0', 0.40, 0),
        tache(150, 112, 100, 28, '#bfe3c6', 0.40, -3),
        tache(460, 116, 110, 26, '#f6a7c0', 0.28, 2),
        carnet(64, 30, -8, 'vert', 92, 116),
        cartable(170, 34, 4, 'bleu', 0.82),
        enveloppe(312, 82, -6, 'orange'),
        telephone(470, 22, 14, 0.8),
        coeur(42, 130, 11, 'rose'),
        coeur(560, 110, 12, 'rouge'),
        coeur(300, 40, 8, 'rose'),
    ])),
}

ENSEIGNANT = {
    # Sur le tableau noir : l'équerre du maître et le théorème de Pythagore à la craie.
    'haut-gauche': svg(360, 270, ''.join([
        equerre(18, 22, -6, 150, 116),
        ecriture(196, 40, 0, 'M0 84 L0 0 L112 84 Z M0 70 H14 V84', CRAIE['blanc'], 4),
        ecriture(186, 150, 0, texte_craie('a² + b² = c²'), CRAIE['jaune'], 3.6, 0.66),
        ecriture(70, 200, 0, 'M-28 0 A28 28 0 1 0 28 0 A28 28 0 1 0 -28 0 M0 0 L20 -20 M-1 0 H1', CRAIE['rose'], 3.4),
    ])),
    # Les lettres et les chiffres de la leçon.
    'haut-droit': svg(280, 190, ''.join([
        ecriture(40, 40, -3, texte_craie('ABC'), CRAIE['blanc'], 4.2),
        ecriture(150, 90, 2, texte_craie('123'), CRAIE['bleu'], 4.2),
        ecriture(70, 140, -8, etoile_craie(22), CRAIE['vert'], 3.4),
    ])),
    # Sur le rebord du tableau : la brosse et les craies, sous une courbe à la craie. Le bas du bandeau coupe
    # ce dessin vers y = 135 : la brosse s'y pose (bas à y = 132).
    'bas-gauche': svg(300, 230, ''.join([
        ecriture(56, 10, 0, 'M0 0 V58 H110 M-6 10 L0 0 L6 10 M100 52 L110 58 L100 64 M8 50 Q44 50 60 28 T106 8', CRAIE['blanc'], 3.4),
        brosse(40, 86, -2),
        craie(190, 118, -4, 'blanc'),
        craie(200, 100, 8, 'jaune', 56),
    ])),
    # Le rapporteur et les copies corrigées au stylo rouge.
    'bas-droit': svg(340, 300, ''.join([
        rapporteur(20, 60, -14, 86),
        copies(166, 120, 8),
        stylo(150, 150, -36, 'rouge', 140),
    ])),
    # Bas de chaque page : craies, brosse, équerre, rapporteur, compas, copies et stylo rouge.
    'bas-de-page': svg(600, 160, ''.join([
        tache(300, 124, 270, 30, '#cfe0f1', 0.45, 0),
        tache(140, 112, 100, 28, '#fde3a7', 0.40, -3),
        equerre(34, 44, 0, 120, 92),
        rapporteur(140, 80, 0, 54),
        brosse(260, 106, -3, 0.9),
        craie(272, 84, -8, 'blanc', 54, 12),
        craie(328, 74, 6, 'jaune', 48, 12),
        copies(418, 58, 6, 0.62),
        stylo(530, 26, 28, 'rouge', 120),
        compas(560, 30, 10, 20, 92),
    ])),
}

ADMINISTRATION = {
    # Les classeurs de l'établissement sur leur étagère et le pot à crayons.
    'haut-gauche': svg(360, 270, ''.join([
        tache(150, 150, 140, 80, '#cfe0f1', 0.50, -6),
        classeur(40, 40, -4, 'bleu'),
        classeur(92, 44, 0, 'vert'),
        classeur(144, 40, 3, 'orange'),
        classeur(198, 35, 14, 'rouge'),
        groupe(20, 202, 0, '<rect x="0" y="0" width="250" height="12" rx="4" fill="#d9ad6f"/>'),
        pot_crayons(262, 124),
    ])),
    # L'agenda et l'horloge : les échéances.
    'haut-droit': svg(280, 190, ''.join([
        tache(150, 100, 120, 60, '#f3e3c3', 0.55, 6),
        calendrier(30, 24, -6, 'bleu', (2, 2)),
        horloge(214, 100, 44),
    ])),
    # La calculatrice, les trombones et le stylo (remontés : le bas du bandeau coupe vers y = 135).
    'bas-gauche': svg(300, 230, ''.join([
        tache(150, 100, 130, 50, '#f3e3c3', 0.50, 0),
        calculatrice(70, 14, -10),
        stylo(190, 6, 26, 'bleu', 124),
        trombone(28, 76, -20, 'rouge'),
        trombone(236, 92, 30, 'vert'),
    ])),
    # La pile de dossiers, le tampon et son cachet.
    'bas-droit': svg(340, 300, ''.join([
        tache(190, 210, 130, 70, '#cfe0f1', 0.48, 8),
        dossier(130, 196, -4, 'vert', 190, 90, False),
        dossier(140, 160, 3, 'bleu', 180, 90, False),
        dossier(130, 110, -2, 'orange', 186, 100),
        cachet(80, 120, 34, 'violet'),
        tampon(40, 160, -10, 'violet'),
    ])),
    # Bas de chaque page : dossiers, classeur, tampon et cachet, calculatrice, trombones.
    'bas-de-page': svg(600, 160, ''.join([
        tache(300, 124, 270, 30, '#cfe0f1', 0.45, 0),
        tache(470, 112, 100, 28, '#f3e3c3', 0.45, 3),
        dossier(50, 92, -3, 'bleu', 150, 60, False),
        dossier(60, 60, 2, 'orange', 140, 64),
        classeur(226, 24, -10, 'vert', 40, 126),
        cachet(330, 104, 28, 'violet'),
        tampon(368, 62, 8, 'violet', 0.85),
        calculatrice(470, 24, 10, 0.88),
        trombone(436, 116, -30, 'rouge'),
        trombone(566, 104, 24, 'bleu'),
    ])),
}

for espace, fichiers in (('eleve', ELEVE), ('famille', FAMILLE), ('enseignant', ENSEIGNANT), ('administration', ADMINISTRATION)):
    dossier_sortie = os.path.join(SORTIE, espace)
    os.makedirs(dossier_sortie, exist_ok=True)
    for nom, contenu in fichiers.items():
        with open(os.path.join(dossier_sortie, nom + '.svg'), 'w', encoding='utf-8') as f:
            f.write(contenu)
        print(f'{espace}/{nom}.svg', len(contenu), 'octets')
