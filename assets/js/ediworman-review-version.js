(function () {
  // SHA-256 runs in the editor even when the site uses a non-secure origin.
  const roundConstants = [
    0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
    0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
    0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
    0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
    0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
    0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
    0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
  ];

  const rotate = (value, bits) => (value >>> bits) | (value << (32 - bits));

  function digest(bytes) {
    const padded = new Uint8Array(Math.ceil((bytes.length + 9) / 64) * 64);
    padded.set(bytes);
    padded[bytes.length] = 0x80;
    const view = new DataView(padded.buffer);
    view.setUint32(padded.length - 8, Math.floor(bytes.length / 0x20000000));
    view.setUint32(padded.length - 4, bytes.length * 8);

    const hash = new Uint32Array([
      0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a,
      0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19,
    ]);
    const words = new Uint32Array(64);

    for (let offset = 0; offset < padded.length; offset += 64) {
      for (let word = 0; word < 16; word++) {
        words[word] = view.getUint32(offset + word * 4);
      }
      for (let word = 16; word < 64; word++) {
        const previous = words[word - 15];
        const recent = words[word - 2];
        const previousSigma = rotate(previous, 7) ^ rotate(previous, 18) ^ (previous >>> 3);
        const recentSigma = rotate(recent, 17) ^ rotate(recent, 19) ^ (recent >>> 10);
        words[word] = words[word - 16] + previousSigma + words[word - 7] + recentSigma;
      }

      let [a, b, c, d, e, f, g, h] = hash;
      for (let round = 0; round < 64; round++) {
        const sumE = rotate(e, 6) ^ rotate(e, 11) ^ rotate(e, 25);
        const choice = (e & f) ^ (~e & g);
        const first = (h + sumE + choice + roundConstants[round] + words[round]) >>> 0;
        const sumA = rotate(a, 2) ^ rotate(a, 13) ^ rotate(a, 22);
        const majority = (a & b) ^ (a & c) ^ (b & c);
        const second = (sumA + majority) >>> 0;
        h = g;
        g = f;
        f = e;
        e = (d + first) >>> 0;
        d = c;
        c = b;
        b = a;
        a = (first + second) >>> 0;
      }
      [a, b, c, d, e, f, g, h].forEach((value, index) => {
        hash[index] += value;
      });
    }
    return Array.from(hash, (word) => word.toString(16).padStart(8, '0')).join('');
  }

  function reviewVersion(title, content, excerpt) {
    const fields = [title, content, excerpt].map((value) => value.replace(/\r\n?/g, '\n'));
    fields[1] = fields[1].replace(
      /<!--[ \t\r\n]+(\/?wp:[a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?)[ \t\r\n]+(?:(\{(?:(?!-->)[\s\S])*?\})[ \t\r\n]+)?(\/?)-->/g,
      (whole, name, attributes = '', selfClosing) => {
        let attrs = attributes;
        if (attrs) {
          try {
            JSON.parse(attrs);
          } catch (error) {
            return whole;
          }
          attrs = attrs.replace(/("(?:\\.|[^"\\])*")|[ \t\r\n]+/g, (token, string) => string || '');
        }
        if (attrs === '{}' || (name === 'wp:paragraph' && attrs === '{"dropCap":false}')) {
          attrs = '';
        }
        return `<!-- ${name} ${attrs ? attrs + ' ' : ''}${selfClosing}-->`;
      },
    );
    return 'v1:' + digest(new TextEncoder().encode(JSON.stringify(fields)));
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = reviewVersion;
  } else {
    window.EDIWORMAN_REVIEW_VERSION = reviewVersion;
  }
})();
