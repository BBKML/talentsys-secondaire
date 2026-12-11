// Prépare la base de démonstration du guide : la vide (DROP puis CREATE DATABASE), puis la remplit
// avec « php artisan talensys:demo --eleves=300 » (environ 8 minutes). Le mot de passe des comptes,
// affiché une seule fois par la commande, est noté dans le stockage du guide (non versionné).
// Refuse toute base dont le nom ne finit pas par _test.

import { spawnSync } from 'node:child_process';
import { existsSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { REGLAGES, artisan, environnement, verifierBase } from './outils.mjs';

verifierBase();
const mysql = process.env.TALENSYS_MYSQL
    || ['C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysql.exe', '/usr/bin/mysql'].find((c) => existsSync(c))
    || 'mysql';
const env = environnement();
const identifiants = ['-u', env.DB_USERNAME ?? 'root', ...(env.DB_PASSWORD ? [`-p${env.DB_PASSWORD}`] : []), '-h', env.DB_HOST ?? '127.0.0.1', '-P', env.DB_PORT ?? '3306'];
const sql = `DROP DATABASE IF EXISTS \`${REGLAGES.base}\`; CREATE DATABASE \`${REGLAGES.base}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`;
const resultat = spawnSync(mysql, [...identifiants, '-e', sql], { encoding: 'utf8' });
if (resultat.status !== 0) throw new Error(`Création de la base ${REGLAGES.base} impossible :\n${resultat.stderr}`);
console.log(`Base ${REGLAGES.base} vidée. Jeu de démonstration en cours (environ 8 minutes)…`);

const sortie = artisan(['talensys:demo', '--eleves=300']);
const trouve = sortie.match(/Mot de passe de tous ces comptes : (\S+) \(/);
if (!trouve) throw new Error('Mot de passe de démonstration introuvable dans la sortie de talensys:demo.');
writeFileSync(join(REGLAGES.stockage, 'mot-de-passe-demo.txt'), trouve[1]);
console.log('Base de démonstration prête ; mot de passe noté dans le stockage du guide.');
