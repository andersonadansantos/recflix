#!/usr/bin/env node
/**
 * Agente DLNA local do RECFLIX.
 *
 * Roda no computador ligado a mesma rede da TV. Descobre aparelhos DLNA/UPnP
 * por SSDP e envia o video (AVTransport: SetAVTransportURI + Play).
 * Nao precisa de nenhuma dependencia: usa apenas modulos do Node.
 *
 * Uso: node tools/dlna-agent.js   (escuta em http://127.0.0.1:3210)
 */
'use strict';

const http = require('http');
const https = require('https');
const dgram = require('dgram');
const crypto = require('crypto');
const { URL } = require('url');

const HOST = '127.0.0.1';
const PORT = Number(process.env.RECFLIX_DLNA_PORT) || 3210;
const SSDP_ADDR = '239.255.255.250';
const SSDP_PORT = 1900;

const registry = new Map();
let lastScan = { at: 0, devices: [] };

function xmlEscape(value) {
  return String(value == null ? '' : value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&apos;');
}

function guessMime(url) {
  if (/\.m3u8($|\?)/i.test(url)) return 'application/vnd.apple.mpegurl';
  if (/\.webm($|\?)/i.test(url)) return 'video/webm';
  if (/\.mkv($|\?)/i.test(url)) return 'video/x-matroska';
  return 'video/mp4';
}

function httpGetText(url, timeoutMs) {
  return new Promise((resolve, reject) => {
    let parsed;
    try { parsed = new URL(url); } catch (e) { return reject(new Error('URL invalida.')); }
    const lib = parsed.protocol === 'https:' ? https : http;
    const req = lib.get(parsed, { timeout: timeoutMs || 2500 }, (res) => {
      if (res.statusCode < 200 || res.statusCode >= 300) {
        res.resume();
        return reject(new Error(`HTTP ${res.statusCode}`));
      }
      let data = '';
      res.setEncoding('utf8');
      res.on('data', (chunk) => {
        data += chunk;
        if (data.length > 200000) req.destroy();
      });
      res.on('end', () => resolve(data));
    });
    req.on('timeout', () => req.destroy(new Error('Tempo esgotado.')));
    req.on('error', reject);
  });
}

/** Manda M-SEARCH por SSDP e devolve as URLs de descricao respondidas. */
function ssdpSearch(timeoutMs) {
  return new Promise((resolve) => {
    const socket = dgram.createSocket({ type: 'udp4', reuseAddr: true });
    const locations = new Map();
    let finished = false;
    const finish = () => {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      try { socket.close(); } catch (e) { /* ignora */ }
      resolve(Array.from(locations.values()));
    };
    const timer = setTimeout(finish, timeoutMs);
    socket.on('error', finish);
    socket.on('message', (msg, rinfo) => {
      const text = msg.toString('utf8');
      const match = /^location:\s*(.+?)\r?$/im.exec(text);
      if (!match) return;
      const location = match[1].trim();
      if (/^https?:\/\//i.test(location) && !locations.has(location)) {
        locations.set(location, { location, address: rinfo.address });
      }
    });
    socket.bind(() => {
      try { socket.setBroadcast(true); } catch (e) { /* ignora */ }
      const message = Buffer.from([
        'M-SEARCH * HTTP/1.1',
        `HOST: ${SSDP_ADDR}:${SSDP_PORT}`,
        'MAN: "ssdp:discover"',
        'MX: 2',
        'ST: urn:schemas-upnp-org:device:MediaRenderer:1',
        '', '',
      ].join('\r\n'));
      socket.send(message, SSDP_PORT, SSDP_ADDR);
      setTimeout(() => { try { socket.send(message, SSDP_PORT, SSDP_ADDR); } catch (e) { /* ignora */ } }, 600);
    });
  });
}

/** Le a descricao XML do aparelho e extrai nome e servico AVTransport. */
async function describe(location) {
  const xml = await httpGetText(location, 3000);
  if (!/<friendlyName>/i.test(xml)) return null;
  const services = xml.match(/<service>[\s\S]*?<\/service>/gi) || [];
  let controlURL = null;
  let serviceType = null;
  for (const block of services) {
    const type = /<serviceType>([\s\S]*?)<\/serviceType>/i.exec(block);
    if (!type || !/AVTransport/i.test(type[1])) continue;
    const control = /<controlURL>([\s\S]*?)<\/controlURL>/i.exec(block);
    if (control) {
      controlURL = control[1].trim();
      serviceType = type[1].trim();
      break;
    }
  }
  if (!controlURL || !serviceType) return null;
  let absoluteControl;
  try { absoluteControl = new URL(controlURL, location).href; } catch (e) { return null; }
  const friendly = /<friendlyName>([\s\S]*?)<\/friendlyName>/i.exec(xml);
  const model = /<modelName>([\s\S]*?)<\/modelName>/i.exec(xml);
  const udn = /<UDN>([\s\S]*?)<\/UDN>/i.exec(xml);
  const id = (udn ? udn[1].trim().replace(/^uuid:/i, '') : crypto.createHash('sha1').update(location).digest('hex')).slice(0, 64);
  return {
    id,
    name: friendly ? friendly[1].trim() : 'TV DLNA',
    model: model ? model[1].trim() : '',
    controlUrl: absoluteControl,
    serviceType,
    location,
  };
}

async function discoverDevices() {
  const entries = await ssdpSearch(2500);
  const devices = [];
  const seen = new Set();
  for (const entry of entries) {
    try {
      const device = await describe(entry.location);
      if (device && !seen.has(device.id)) {
        seen.add(device.id);
        devices.push(device);
      }
    } catch (e) { /* aparelho sem descricao valida */ }
  }
  return devices;
}

async function scan(force) {
  if (!force && lastScan.devices.length && Date.now() - lastScan.at < 4000) {
    return lastScan.devices;
  }
  const devices = await discoverDevices();
  registry.clear();
  devices.forEach((device) => registry.set(device.id, device));
  lastScan = { at: Date.now(), devices };
  return devices;
}

function soap(device, action, bodyXml, timeoutMs) {
  return new Promise((resolve, reject) => {
    const envelope = '<?xml version="1.0" encoding="utf-8"?>'
      + '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" s:encodingStyle="http://schemas.xmlsoap.org/soap/encoding/">'
      + '<s:Body>' + bodyXml + '</s:Body></s:Envelope>';
    let parsed;
    try { parsed = new URL(device.controlUrl); } catch (e) { return reject(new Error('Endereco de controle invalido.')); }
    const lib = parsed.protocol === 'https:' ? https : http;
    const req = lib.request({
      hostname: parsed.hostname,
      port: parsed.port || 80,
      path: parsed.pathname + parsed.search,
      method: 'POST',
      headers: {
        'Content-Type': 'text/xml; charset="utf-8"',
        'Content-Length': Buffer.byteLength(envelope),
        SOAPACTION: `"${device.serviceType}#${action}"`,
        Connection: 'close',
      },
    }, (res) => {
      let data = '';
      res.setEncoding('utf8');
      res.on('data', (chunk) => {
        data += chunk;
        if (data.length > 200000) req.destroy();
      });
      res.on('end', () => {
        if (res.statusCode >= 200 && res.statusCode < 300) resolve(data);
        else reject(new Error(`A TV respondeu HTTP ${res.statusCode}.`));
      });
    });
    req.setTimeout(timeoutMs || 8000, () => req.destroy(new Error('Tempo esgotado ao falar com a TV.')));
    req.on('error', reject);
    req.end(envelope);
  });
}

function didlMetadata(title, url, mime) {
  return '<DIDL-Lite xmlns="urn:schemas-upnp-org:metadata-1-0/DIDL-Lite/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:upnp="urn:schemas-upnp-org:metadata-1-0/upnp/">'
    + '<item id="0" parentID="-1" restricted="1">'
    + `<dc:title>${xmlEscape(title)}</dc:title>`
    + '<upnp:class>object.item.videoItem</upnp:class>'
    + `<res protocolInfo="http-get:*:${mime}:*">${xmlEscape(url)}</res>`
    + '</item></DIDL-Lite>';
}

function hms(seconds) {
  const total = Math.max(0, Math.floor(Number(seconds) || 0));
  const h = String(Math.floor(total / 3600)).padStart(2, '0');
  const m = String(Math.floor((total % 3600) / 60)).padStart(2, '0');
  const s = String(total % 60).padStart(2, '0');
  return `${h}:${m}:${s}`;
}

async function playOnDevice(device, payload) {
  const mime = guessMime(payload.url);
  const metadata = didlMetadata(payload.title || 'RECFLIX', payload.url, mime);
  await soap(device, 'SetAVTransportURI',
    `<u:SetAVTransportURI xmlns:u="${device.serviceType}"><InstanceID>0</InstanceID>`
    + `<CurrentURI>${xmlEscape(payload.url)}</CurrentURI>`
    + `<CurrentURIMetaData>${xmlEscape(metadata)}</CurrentURIMetaData></u:SetAVTransportURI>`);
  await soap(device, 'Play',
    `<u:Play xmlns:u="${device.serviceType}"><InstanceID>0</InstanceID><Speed>1</Speed></u:Play>`);
  if (!payload.live && Number(payload.position) > 5) {
    try {
      await soap(device, 'Seek',
        `<u:Seek xmlns:u="${device.serviceType}"><InstanceID>0</InstanceID>`
        + `<Unit>REL_TIME</Unit><Target>${hms(payload.position)}</Target></u:Seek>`);
    } catch (e) { /* alguns aparelhos nao aceitam Seek */ }
  }
}

function stopOnDevice(device) {
  return soap(device, 'Stop', `<u:Stop xmlns:u="${device.serviceType}"><InstanceID>0</InstanceID></u:Stop>`);
}

function json(res, status, payload, origin) {
  const body = JSON.stringify(payload);
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    'Content-Length': Buffer.byteLength(body),
    'Cache-Control': 'no-store',
    'Access-Control-Allow-Origin': origin || '*',
    'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
    'Access-Control-Allow-Headers': 'Content-Type, Accept',
    'Access-Control-Allow-Private-Network': 'true',
  });
  res.end(body);
}

function readBody(req) {
  return new Promise((resolve, reject) => {
    let data = '';
    req.setEncoding('utf8');
    req.on('data', (chunk) => {
      data += chunk;
      if (data.length > 32768) {
        req.destroy();
        reject(new Error('Corpo muito grande.'));
      }
    });
    req.on('end', () => resolve(data));
    req.on('error', reject);
  });
}

const server = http.createServer(async (req, res) => {
  const origin = req.headers.origin || '*';
  const url = new URL(req.url || '/', `http://${HOST}:${PORT}`);
  if (req.method === 'OPTIONS') {
    res.writeHead(204, {
      'Access-Control-Allow-Origin': origin,
      'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
      'Access-Control-Allow-Headers': 'Content-Type, Accept',
      'Access-Control-Allow-Private-Network': 'true',
      'Access-Control-Max-Age': '600',
    });
    res.end();
    return;
  }
  try {
    if (req.method === 'GET' && url.pathname === '/health') {
      json(res, 200, { ok: true, name: 'recflix-dlna', version: 1 }, origin);
      return;
    }
    if (req.method === 'GET' && url.pathname === '/devices') {
      const devices = await scan(url.searchParams.get('refresh') === '1');
      json(res, 200, {
        ok: true,
        devices: devices.map((d) => ({ id: d.id, name: d.name, model: d.model, address: (() => { try { return new URL(d.location).hostname; } catch (e) { return ''; } })() })),
      }, origin);
      return;
    }
    if (req.method === 'POST' && url.pathname === '/cast') {
      let body;
      try { body = JSON.parse(await readBody(req)); } catch (e) { json(res, 400, { ok: false, error: 'Pedido invalido.' }, origin); return; }
      const videoUrl = String(body.url || '');
      if (!/^https?:\/\//i.test(videoUrl) || videoUrl.length > 2000) {
        json(res, 422, { ok: false, error: 'Link de video invalido.' }, origin);
        return;
      }
      const deviceId = String(body.deviceId || '');
      let device = registry.get(deviceId);
      if (!device) {
        await scan(true);
        device = registry.get(deviceId);
      }
      if (!device) {
        json(res, 404, { ok: false, error: 'TV nao encontrada. Procure as TVs novamente.' }, origin);
        return;
      }
      const payload = {
        url: videoUrl,
        title: String(body.title || 'RECFLIX').slice(0, 160),
        live: !!body.live,
        position: Number(body.position) || 0,
      };
      try {
        await playOnDevice(device, payload);
      } catch (err) {
        json(res, 502, { ok: false, error: `A TV nao aceitou o video: ${err.message}` }, origin);
        return;
      }
      json(res, 200, { ok: true, device: { id: device.id, name: device.name } }, origin);
      return;
    }
    if (req.method === 'POST' && url.pathname === '/stop') {
      let body = {};
      try { body = JSON.parse(await readBody(req)); } catch (e) { /* ignora */ }
      const device = registry.get(String(body.deviceId || '')) || (await scan(true)).find((d) => d.id === String(body.deviceId || ''));
      if (!device) { json(res, 404, { ok: false, error: 'TV nao encontrada.' }, origin); return; }
      try { await stopOnDevice(device); } catch (err) { json(res, 502, { ok: false, error: err.message }, origin); return; }
      json(res, 200, { ok: true }, origin);
      return;
    }
    json(res, 404, { ok: false, error: 'Rota desconhecida.' }, origin);
  } catch (err) {
    json(res, 500, { ok: false, error: (err && err.message) || 'Erro interno.' }, origin);
  }
});

server.on('error', (err) => {
  if (err && err.code === 'EADDRINUSE') {
    console.error(`Porta ${PORT} em uso. Feche o outro agente DLNA ou defina RECFLIX_DLNA_PORT.`);
  } else {
    console.error('Erro no agente DLNA:', err && err.message ? err.message : err);
  }
  process.exit(1);
});

server.listen(PORT, HOST, () => {
  console.log(`Agente DLNA do RECFLIX em http://${HOST}:${PORT}`);
  console.log('Deixe esta janela aberta enquanto transmite para a TV.');
  scan(true).then((devices) => {
    if (!devices.length) {
      console.log('Nenhuma TV DLNA encontrada agora. Confira se a TV esta ligada e na mesma rede.');
    } else {
      console.log('TVs encontradas:');
      devices.forEach((d) => console.log(`  - ${d.name}${d.model ? ` (${d.model})` : ''}`));
    }
  }).catch(() => {});
});
