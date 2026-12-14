# Checklist du serveur — jour de l'installation

À imprimer, cocher et ranger avec le mot de passe des sauvegardes. Détails : [installation.md](installation.md), § 5 à 7.

Établissement : ............................................  Date : ....../....../..........  Technicien : ..............................

## Démarrage après une coupure de courant

- [ ] MySQL installé comme **service Windows**, démarrage automatique (`sc query` affiche `RUNNING`)
- [ ] Apache installé comme **service Windows**, démarrage automatique
- [ ] Laragon : « Tout démarrer automatiquement » **décoché**
- [ ] BIOS : « Restore on AC Power Loss » (ou « AC Power Recovery ») sur **Power On**
- [ ] Essai : serveur débranché puis rebranché → il redémarre seul, TalentSys s'ouvre depuis un autre poste **sans ouvrir de session**
- [ ] Mise en veille et veille prolongée désactivées (`powercfg`)
- [ ] Windows Update : heures d'activité de 6 h à 23 h
- [ ] **Onduleur** branché sur le serveur et le commutateur réseau

## Tâches automatiques

- [ ] Tâche « TalentSys planificateur » sous le compte SYSTEM, chaque minute, dernier résultat 0
- [ ] Test par le compte SYSTEM : « Tout est en ordre pour ce compte » (`talensys:verifier-serveur`)
- [ ] Service « TalentSysFile » (NSSM) : `SERVICE_RUNNING`, démarrage automatique

## Sauvegardes

- [ ] `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` renseigné, **noté sur papier et mis au coffre**
- [ ] `TALENSYS_SAUVEGARDE_COPIE` sur un disque externe ou un partage réseau
- [ ] Première sauvegarde lancée à la main et visible sur l'écran « Sauvegardes »
- [ ] Restauration essayée une fois sur un autre poste

## Réglages

- [ ] `.env` : `APP_ENV=production`, `APP_DEBUG=false`
- [ ] Site ouvert hors de l'établissement : `APP_URL` en `https://`, pas de ligne `SESSION_SECURE_COOKIE=false`
- [ ] Mot de passe administrateur changé à la première connexion
- [ ] Envoi d'e-mail testé (Paramètres → Communication)

## Le lendemain

- [ ] La sauvegarde de 22 h figure sur l'écran « Sauvegardes »
- [ ] L'accueil du super administrateur ne montre **aucune alerte rouge**

Signature du technicien : ...............................   Signature du chef d'établissement : ...............................
