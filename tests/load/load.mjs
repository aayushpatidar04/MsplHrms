// Simple closed-loop load test. node tests/load/load.mjs <baseUrl> <password> [concurrency] [seconds]
import { randomUUID } from 'node:crypto';
const [, , base, password, concurrency = '20', seconds = '15'] = process.argv;
const users = ['executive', 'manager', 'head', 'hr', 'finance', 'management', 'engineer', 'servicehead'];
const tokens = [];
for (const u of users) {
    const r = await fetch(`${base}/api/v1/auth/login`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ email: `${u}@example.com`, password, device_uuid: `load-${u}`, platform: 'web' }) });
    tokens.push((await r.json()).data.token);
}
const mix = { me: ['GET', '/me'], dashboard: ['GET', '/dashboard'], approvals: ['GET', '/approvals/pending'], attendance: ['GET', '/attendance/history'], leave: ['GET', '/leave/requests'], punch: ['POST', '/attendance/break-start'] };
const times = {};
const status = {};
const end = Date.now() + seconds * 1000;
await Promise.all(Array.from({ length: Number(concurrency) }, async (_, n) => {
    let i = n;
    while (Date.now() < end) {
        const [name, [method, path]] = Object.entries(mix)[i % 6];
        const start = performance.now();
        const r = await fetch(`${base}/api/v1${path}`, { method, headers: { Authorization: `Bearer ${tokens[i++ % tokens.length]}`, Accept: 'application/json', 'Content-Type': 'application/json' }, body: method === 'POST' ? JSON.stringify({ uuid: randomUUID() }) : undefined });
        await r.arrayBuffer();
        (times[name] ??= []).push(performance.now() - start);
        status[r.status] = (status[r.status] ?? 0) + 1;
    }
}));
const p = (a, q) => a.sort((x, y) => x - y)[Math.floor(a.length * q)]?.toFixed(0);
console.table(Object.fromEntries(Object.entries(times).map(([k, v]) => [k, { requests: v.length, 'p50 ms': p(v, 0.5), 'p95 ms': p(v, 0.95) }])));
console.log('status codes', status, 'requests/s', (Object.values(times).flat().length / seconds).toFixed(0));
