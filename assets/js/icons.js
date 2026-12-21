/* Line icons and the drawings used on the public pages. */
const ICONS = {
  wrench:'M14.7 6.3a4 4 0 0 0-5.4 5.1L3.5 17.2a1.8 1.8 0 0 0 2.6 2.6l5.8-5.8a4 4 0 0 0 5.1-5.4l-2.4 2.4-2.2-.6-.6-2.2z',
  oil:'M12 3s6 6.2 6 10.5A6 6 0 0 1 6 13.5C6 9.2 12 3 12 3z',
  brake:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z M12 3v3 M12 18v3 M3 12h3 M18 12h3',
  snow:'M12 2v20 M4.2 7l15.6 10 M19.8 7L4.2 17 M9 4l3 2 3-2 M9 20l3-2 3 2',
  wheel:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8z M12 3v5 M12 16v5 M3 12h5 M16 12h5',
  search:'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14z M20 20l-4-4',
  engine:'M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7z M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M19 5l-2 2 M7 17l-2 2',
  calendar:'M4 6h16v14H4z M4 10h16 M8 3v4 M16 3v4',
  car:'M3 14l2-6a2 2 0 0 1 2-1h10a2 2 0 0 1 2 1l2 6v4H3z M3 14h18 M7 18v2 M17 18v2',
  box:'M3 7l9-4 9 4v10l-9 4-9-4z M3 7l9 4 9-4 M12 11v10',
  chart:'M4 20V10 M10 20V4 M16 20v-8 M22 20H2',
  users:'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M2 21a7 7 0 0 1 14 0 M17 4a4 4 0 0 1 0 7 M22 21a6 6 0 0 0-4-5.6',
  tag:'M3 12V3h9l9 9-9 9z M7.5 7.5h.01',
  bell:'M6 16V11a6 6 0 0 1 12 0v5l2 2H4z M10 21h4',
  board:'M4 4h6v16H4z M14 4h6v9h-6z',
  file:'M6 3h9l4 4v14H6z M14 3v5h5 M9 13h7 M9 17h7',
  check:'M5 12l5 5 9-10',
  out:'M9 4H4v16h5 M16 8l5 4-5 4 M21 12H9',
  plus:'M12 5v14M5 12h14',
  clock:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 7v5l3 2',
  msg:'M4 5h16v11H9l-5 4z',
  alert:'M12 3l10 18H2z M12 10v5 M12 18h.01',
  phone:'M7 2h10v20H7z M11 18h2',
  home:'M3 11l9-8 9 8 M5 10v10h14V10',
  truck:'M2 6h12v10H2z M14 9h5l3 3v4h-8 M6 18a2 2 0 1 0 0 .01 M17 18a2 2 0 1 0 0 .01',
  money:'M3 6h18v12H3z M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
  shield:'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z M9 12l2 2 4-4',
  star:'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z',
  arrow:'M5 12h14 M13 6l6 6-6 6',
  garage:'M3 21V9l9-6 9 6v12 M7 21v-8h10v8 M7 15h10',
};
const ic = (n, cls = '') => `<svg class="i ${cls}" viewBox="0 0 24 24" aria-hidden="true">${ICONS[n].split(' M').map((d, i) => `<path d="${i ? 'M' : ''}${d}"/>`).join('')}</svg>`;

/* the car body is reused by the scene and the step drawings */
const CAR = (body = '#d92d20', dark = '#a41d14') => `
<path d="M96,252 L96,216 Q98,197 118,191 L150,186 L204,139 Q214,131 232,130 L330,130 Q351,131 364,142 L412,184 L456,192 Q480,197 484,215 L486,248 Q486,258 476,259 L430,259 A40,40 0 0 0 350,259 L210,259 A40,40 0 0 0 130,259 L108,259 Q96,258 96,252 Z" fill="${body}"/>
<path d="M96,236 L486,236 L486,248 Q486,258 476,259 L108,259 Q96,258 96,252Z" fill="${dark}"/>
<path d="M164 186 L210 146 Q217 139 230 139 L262 139 L262 186 Z" fill="#cfe6f7"/><path d="M272 139 L328 139 Q344 140 356 150 L392 184 L272 186 Z" fill="#cfe6f7"/>
<path d="M176 180 L214 147 L226 147 L188 180 Z" fill="#fff" opacity=".55"/>
<path d="M267 136 L267 238 M392 186 L398 238" stroke="${dark}" stroke-width="2.5" fill="none"/>
<rect x="232" y="200" width="22" height="5" rx="2.5" fill="${dark}"/><rect x="352" y="200" width="22" height="5" rx="2.5" fill="${dark}"/>
<path d="M458 199 L482 204 L483 220 L464 218 Z" fill="#fff8d6"/><path d="M98 202 L114 199 L114 222 L98 224 Z" fill="#ff6b5e"/>
${[170, 390].map(x => `<g><circle cx="${x}" cy="262" r="36" fill="#1b2230"/><circle cx="${x}" cy="262" r="21" fill="#dfe5ee"/><circle cx="${x}" cy="262" r="21" fill="none" stroke="#9aa6b8" stroke-width="3" stroke-dasharray="6 5"/><circle cx="${x}" cy="262" r="6" fill="#5d6a80"/></g>`).join('')}`;

const SCENE = `<svg viewBox="0 0 640 470" role="img" aria-label="Jaya Motor workshop with a red car parked outside">
<defs><linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#9cc3ff"/><stop offset="1" stop-color="#e8f1ff"/></linearGradient></defs>
<rect width="640" height="470" fill="url(#sky)"/>
<circle cx="548" cy="86" r="62" fill="#fff6c7" opacity=".6"/><circle cx="548" cy="86" r="38" fill="#ffd966"/>
<g fill="#fff" opacity=".9"><ellipse cx="120" cy="70" rx="52" ry="16"/><ellipse cx="160" cy="58" rx="34" ry="14"/><ellipse cx="380" cy="110" rx="44" ry="13"/><ellipse cx="410" cy="100" rx="28" ry="11"/></g>
<path d="M0 330 Q120 270 260 320 T520 310 T640 300 V380 H0Z" fill="#cfe2d4"/>
<g><rect x="470" y="236" width="12" height="100" fill="#8b6b4a"/><circle cx="476" cy="214" r="46" fill="#3fa66b"/><circle cx="446" cy="238" r="30" fill="#4db97b"/><circle cx="508" cy="240" r="30" fill="#3a9a62"/></g>
<g><rect x="40" y="150" width="400" height="214" fill="#fff"/><rect x="40" y="150" width="400" height="214" fill="#dbe6f7" opacity=".35"/><rect x="40" y="120" width="400" height="44" fill="#1356e8"/><rect x="40" y="160" width="400" height="6" fill="#0b3fb5"/>
<text x="240" y="152" fill="#fff" font-family="Barlow Semi Condensed,Arial" font-weight="800" font-size="30" text-anchor="middle" letter-spacing="2">JAYA MOTOR</text>
${[64, 244].map(x => `<g><rect x="${x}" y="196" width="132" height="168" fill="#e9eef7"/>${Array.from({ length: 10 }, (_, i) => `<rect x="${x}" y="${196 + i * 17}" width="132" height="2.5" fill="#c3cee0"/>`).join('')}<rect x="${x - 6}" y="190" width="144" height="8" fill="#0b3fb5"/></g>`).join('')}
<rect x="196" y="190" width="48" height="174" fill="#fff"/><rect x="392" y="232" width="30" height="46" fill="#bcd7ff"/><rect x="392" y="232" width="30" height="46" fill="none" stroke="#0b3fb5" stroke-width="3"/></g>
<rect y="364" width="640" height="106" fill="#6d778a"/><rect y="360" width="640" height="10" fill="#d4dbe8"/>
<g fill="#fff" opacity=".85">${Array.from({ length: 8 }, (_, i) => `<rect x="${10 + i * 84}" y="428" width="48" height="6" rx="3"/>`).join('')}</g>
<ellipse cx="420" cy="398" rx="150" ry="9" fill="#000" opacity=".22"/>
<g transform="translate(290 276) scale(.62) translate(-96 -130)">${CAR()}</g>
<g transform="translate(262 394)"><path d="M0 0 L10 -36 L20 0Z" fill="#ff7a1a"/><rect x="-3" y="-3" width="26" height="6" rx="2" fill="#c85a0d"/><rect x="3" y="-20" width="14" height="5" fill="#fff"/></g>
</svg>`;

const STEPART = [
  /* book */ `<svg viewBox="0 0 320 180"><rect x="70" y="24" width="180" height="136" rx="14" fill="#fff"/><rect x="70" y="24" width="180" height="34" rx="14" fill="#1356e8"/><rect x="70" y="44" width="180" height="14" fill="#1356e8"/>${Array.from({ length: 12 }, (_, i) => `<rect x="${86 + (i % 4) * 40}" y="${72 + Math.floor(i / 4) * 28}" width="26" height="18" rx="5" fill="${i === 6 ? '#ff7a1a' : '#e3ebf8'}"/>`).join('')}<rect x="92" y="14" width="8" height="22" rx="4" fill="#0b3fb5"/><rect x="220" y="14" width="8" height="22" rx="4" fill="#0b3fb5"/></svg>`,
  /* drop off */ `<svg viewBox="0 0 320 180"><rect y="132" width="320" height="48" fill="#6d778a"/><g transform="translate(60 56) scale(.5) translate(-96 -130)">${CAR()}</g><g transform="translate(236 70)"><circle cx="14" cy="10" r="10" fill="#f2c9a0"/><rect x="2" y="22" width="24" height="40" rx="8" fill="#1356e8"/><rect x="26" y="26" width="16" height="6" rx="3" fill="#1356e8"/><circle cx="48" cy="29" r="6" fill="#ffd966"/><rect x="45" y="32" width="2.5" height="9" fill="#8a7a00"/><rect x="46" y="38" width="6" height="3" fill="#8a7a00"/></g></svg>`,
  /* track */ `<svg viewBox="0 0 320 180"><rect x="112" y="12" width="96" height="156" rx="16" fill="#0f1c33"/><rect x="118" y="24" width="84" height="132" rx="8" fill="#fff"/><rect x="126" y="34" width="50" height="8" rx="4" fill="#0f1c33"/>${[0, 1, 2, 3].map(i => `<circle cx="134" cy="${66 + i * 22}" r="7" fill="${i < 2 ? '#1356e8' : i === 2 ? '#ff7a1a' : '#dfe6f3'}"/><rect x="148" y="${62 + i * 22}" width="${40 - i * 3}" height="8" rx="4" fill="${i < 3 ? '#9fb4d9' : '#e3ebf8'}"/>`).join('')}<rect x="48" y="40" width="48" height="30" rx="8" fill="#fff"/><path d="M60 52l6 6 12-12" stroke="#0f7a58" stroke-width="5" fill="none" stroke-linecap="round" stroke-linejoin="round"/><rect x="226" y="96" width="50" height="30" rx="8" fill="#fff"/><circle cx="240" cy="111" r="5" fill="#ff7a1a"/><rect x="250" y="107" width="18" height="8" rx="4" fill="#9fb4d9"/></svg>`,
  /* collect */ `<svg viewBox="0 0 320 180"><rect y="132" width="320" height="48" fill="#6d778a"/><g transform="translate(88 50) scale(.55) translate(-96 -130)">${CAR('#1356e8', '#0b3fb5')}</g><g transform="translate(228 48)"><circle cx="30" cy="30" r="30" fill="#fff"/><path d="M16 31l10 10 20-22" stroke="#0f7a58" stroke-width="7" fill="none" stroke-linecap="round" stroke-linejoin="round"/></g></svg>`,
];
