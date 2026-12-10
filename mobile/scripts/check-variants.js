#!/usr/bin/env node
/**
 * Verifica que `expo config` resuelva la identidad correcta por variante y que falle sin variante.
 * Uso: npm run config:check
 */
const { execFileSync } = require('node:child_process');

const cases = [
  { variant: 'conurbania', env: 'production', name: 'Conurbania', bundle: 'com.conurbania.app', api: 'https://conurbaniabar.up.railway.app/api', projectId: '8079310e-3205-4c1e-88d3-22964fb97c60' },
  { variant: 'conurbania', env: 'staging', name: 'Conurbania', bundle: 'com.conurbania.app', api: 'https://conurbaniabar.up.railway.app/api' },
  { variant: 'patuka', env: 'production', name: 'Patuka', bundle: 'com.patuka.app', api: 'https://patuka.up.railway.app/api' },
  { variant: 'base', env: 'development', name: 'Al Toque', bundle: 'com.enst.altoque', api: 'http://127.0.0.1:8000/api' },
];

function run(extraEnv) {
  const env = { ...process.env, ...extraEnv };
  delete env.EXPO_PUBLIC_API_URL;
  if (!extraEnv.APP_VARIANT) delete env.APP_VARIANT;
  return execFileSync('npx', ['expo', 'config', '--type', 'public', '--json'], {
    env,
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  });
}

let failed = 0;
for (const c of cases) {
  const cfg = JSON.parse(run({ APP_VARIANT: c.variant, APP_ENV: c.env }));
  const checks = [
    ['name', cfg.name, c.name],
    ['ios.bundleIdentifier', cfg.ios?.bundleIdentifier, c.bundle],
    ['android.package', cfg.android?.package, c.bundle],
    ['extra.apiUrl', cfg.extra?.apiUrl, c.api],
    ['extra.variant', cfg.extra?.variant, c.variant],
  ];
  if (c.projectId) checks.push(['extra.eas.projectId', cfg.extra?.eas?.projectId, c.projectId]);
  for (const [field, got, want] of checks) {
    const ok = got === want;
    if (!ok) failed += 1;
    console.log(`${ok ? 'OK  ' : 'FAIL'} ${c.variant}/${c.env} ${field} = ${got}${ok ? '' : ` (esperado ${want})`}`);
  }
}

const negatives = [
  { label: 'sin APP_VARIANT', env: {} },
  { label: 'APP_VARIANT inválida', env: { APP_VARIANT: 'otra' } },
  { label: 'base en production sin URL', env: { APP_VARIANT: 'base', APP_ENV: 'production' } },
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

if (failed) {
  console.error(`\n${failed} verificaciones fallaron`);
  process.exit(1);
}
console.log('\nTodas las variantes resuelven bien.');
