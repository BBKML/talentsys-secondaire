// Lecteur PDF du portail des familles : la seule page du portail qui charge du JavaScript, et
// seulement quand elle affiche un PDF (écart assumé à CA-POR-02, décision du client du 06/12/2026).
// Sans JavaScript, la page propose d'ouvrir le fichier dans le navigateur.
import { monterLecteurPdf } from './lecteur-pdf.js'

document.querySelectorAll('[data-lecteur-pdf]').forEach((racine) => monterLecteurPdf(racine))
