#!/usr/bin/env node
/**
 * Verifica que `expo config` resuelva la identidad de Patuka y que falle sin variante,
 * y que ningún perfil de eas.json apunte a otra marca.
 * Uso: npm run config:check
 */
const { execFileSync } = require('node:child_process');

const PATUKA = { name: 'Patuka', slug: 'patuka', scheme: 'patuka', owner: 'smansilla', bundle: 'com.patuka.app' };

const cases = [
  { env: 'production', api: 'https://patuka.up.railway.app/api', projectId: '00000000-0000-4000-8000-000000000000' },
  { env: 'development', api: 'http://127.0.0.1:8000/api' },
];

function run(extraEnv) {
  const env = { ...process.env, ...extraEnv };
  delete env.EXPO_PUBLIC_API_URL;
  delete env.EAS_PROJECT_ID;
  delete env.EAS_PROJECT_ID_PATUKA;
  if (!extraEnv.APP_VARIANT) delete env.APP_VARIANT;
  if (extraEnv.EAS_PROJECT_ID) env.EAS_PROJECT_ID = extraEnv.EAS_PROJECT_ID;
  return execFileSync('npx', ['expo', 'config', '--type', 'public', '--json'], {
    env,
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  });
}

let failed = 0;
const check = (label, got, want) => {
  const ok = got === want;
  if (!ok) failed += 1;
  console.log(`${ok ? 'OK  ' : 'FAIL'} ${label} = ${got}${ok ? '' : ` (esperado ${want})`}`);
};

for (const c of cases) {
  const cfg = JSON.parse(run({ APP_VARIANT: 'patuka', APP_ENV: c.env, ...(c.projectId ? { EAS_PROJECT_ID: c.projectId } : {}) }));
  const p = `patuka/${c.env}`;
  check(`${p} name`, cfg.name, PATUKA.name);
  check(`${p} slug`, cfg.slug, PATUKA.slug);
  check(`${p} scheme`, cfg.scheme, PATUKA.scheme);
  check(`${p} owner`, cfg.owner, PATUKA.owner);
  check(`${p} version`, cfg.version, '2.0.0');
  check(`${p} ios.bundleIdentifier`, cfg.ios?.bundleIdentifier, PATUKA.bundle);
  check(`${p} android.package`, cfg.android?.package, PATUKA.bundle);
  check(`${p} extra.apiUrl`, cfg.extra?.apiUrl, c.api);
  check(`${p} extra.variant`, cfg.extra?.variant, 'patuka');
  check(`${p} icon`, cfg.icon, './assets/patuka/icon.png');
  if (c.projectId) check(`${p} extra.eas.projectId (EAS_PROJECT_ID)`, cfg.extra?.eas?.projectId, c.projectId);
  else check(`${p} sin projectId`, cfg.extra?.eas?.projectId, undefined);
}

const negatives = [
  { label: 'sin APP_VARIANT', env: {} },
  { label: 'APP_VARIANT=conurbania', env: { APP_VARIANT: 'conurbania' } },
  { label: 'APP_VARIANT inválida', env: { APP_VARIANT: 'otra' } },
];
for (const n of negatives) {
  try {
    run(n.env);
    failed += 1;
    console.log(`FAIL ${n.label}: la config resolvió y debía fallar`);
  } catch (e) {
    const msg = String(e.stderr || e.message).split('\n').find((l) => /APP_VARIANT|URL de API|inválida/.test(l)) || 'error';
    console.log(`OK   ${n.label}: falla -> ${msg.trim()}`);
  }
}

// eas.json: todos los perfiles de build resuelven a APP_VARIANT=patuka y ninguno menciona otra marca.
const eas = require('../eas.json');
const builds = eas.build ?? {};
const resolveEnv = (name, seen = new Set()) => {
  if (seen.has(name)) throw new Error(`ciclo de extends en ${name}`);
  seen.add(name);
  const prof = builds[name] ?? {};
  const parent = prof.extends ? resolveEnv(prof.extends, seen) : {};
  return { ...parent, ...(prof.env ?? {}) };
};
for (const name of Object.keys(builds)) {
  if (name === 'common') continue;
  check(`eas.json ${name} APP_VARIANT`, resolveEnv(name).APP_VARIANT, 'patuka');
}
for (const alias of ['development', 'preview', 'production']) {
  check(`eas.json alias ${alias} existe`, alias in builds, true);
}
const raw = JSON.stringify(eas).toLowerCase();
check('eas.json sin referencias a conurbania', raw.includes('conurbania'), false);

if (failed) {
  console.error(`\n${failed} verificaciones fallaron`);
  process.exit(1);
}
console.log('\nLa variante Patuka resuelve bien y eas.json solo apunta a Patuka.');
