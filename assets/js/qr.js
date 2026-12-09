/**
 * Generator QR Code ISO/IEC 18004 (Model 2, Versi 1-10, Byte Mode, ECC Level M) murni JS.
 * Menghasilkan matriks modul biner dan SVG siap cetak tanpa ketergantungan layanan eksternal.
 */
const QrGen = (() => {
  // GF(256) dengan polinomial primitif 0x11d
  const EXP = new Uint8Array(512);
  const LOG = new Uint8Array(256);
  {
    let x = 1;
    for (let i = 0; i < 255; i++) {
      EXP[i] = x;
      LOG[x] = i;
      x <<= 1;
      if (x & 0x100) x ^= 0x11d;
    }
    for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];
  }

  function gfMul(a, b) {
    return a === 0 || b === 0 ? 0 : EXP[LOG[a] + LOG[b]];
  }

  function rsGeneratorPoly(deg) {
    let poly = [1];
    for (let i = 0; i < deg; i++) {
      const next = new Array(poly.length + 1).fill(0);
      const factor = EXP[i];
      for (let j = 0; j < poly.length; j++) {
        next[j] ^= poly[j];
        next[j + 1] ^= gfMul(poly[j], factor);
      }
      poly = next;
    }
    return poly;
  }

  function rsEncode(data, ecLen) {
    const gen = rsGeneratorPoly(ecLen);
    const res = new Uint8Array(data.length + ecLen);
    res.set(data);
    for (let i = 0; i < data.length; i++) {
      const coef = res[i];
      if (coef !== 0) {
        for (let j = 0; j < gen.length; j++) {
          res[i + j] ^= gfMul(gen[j], coef);
        }
      }
    }
    return res.slice(data.length);
  }

  // Tabel blok ECC Level M untuk Versi 1..10: [totalDataBytes, ecBytesPerBlock, [block1Data, count1, block2Data, count2]]
  const SPEC_M = {
    1:  [16, 10, [16, 1]],
    2:  [28, 16, [28, 1]],
    3:  [44, 26, [44, 1]],
    4:  [64, 18, [32, 2]],
    5:  [86, 24, [43, 2]],
    6:  [108, 16, [27, 4]],
    7:  [124, 18, [31, 4]],
    8:  [154, 22, [38, 2, 39, 2]],
    9:  [182, 22, [36, 3, 37, 2]],
    10: [216, 26, [43, 4, 44, 1]],
  };

  const ALIGN_POS = {
    1: [],
    2: [6, 18],
    3: [6, 22],
    4: [6, 26],
    5: [6, 30],
    6: [6, 34],
    7: [6, 22, 38],
    8: [6, 24, 42],
    9: [6, 26, 46],
    10: [6, 28, 50],
  };

  function chooseVersion(byteLen) {
    for (let v = 1; v <= 10; v++) {
      const totalDataBits = SPEC_M[v][0] * 8;
      const countBits = v <= 9 ? 8 : 16;
      if (4 + countBits + byteLen * 8 <= totalDataBits) {
        return v;
      }
    }
    throw new Error('URL terlalu panjang untuk QR Code (maksimal ~213 karakter).');
  }

  function encodeData(bytes, version) {
    const [totalBytes, ecPerBlock, blocksSpec] = SPEC_M[version];
    const bits = [];
    const pushBits = (val, len) => {
      for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1);
    };

    pushBits(0b0100, 4); // Byte mode
    pushBits(bytes.length, version <= 9 ? 8 : 16);
    for (const b of bytes) pushBits(b, 8);

    const capBits = totalBytes * 8;
    const termLen = Math.min(4, capBits - bits.length);
    pushBits(0, termLen);
    while (bits.length % 8 !== 0) bits.push(0);

    const dataBytes = [];
    for (let i = 0; i < bits.length; i += 8) {
      let byte = 0;
      for (let j = 0; j < 8; j++) byte = (byte << 1) | bits[i + j];
      dataBytes.push(byte);
    }

    const pads = [0xec, 0x11];
    let pi = 0;
    while (dataBytes.length < totalBytes) {
      dataBytes.push(pads[pi++ % 2]);
    }

    // Pecah ke blok dan hitung ECC masing-masing
    const dataBlocks = [];
    const ecBlocks = [];
    let offset = 0;
    for (let i = 0; i < blocksSpec.length; i += 2) {
      const bLen = blocksSpec[i];
      const bCnt = blocksSpec[i + 1];
      for (let c = 0; c < bCnt; c++) {
        const slice = dataBytes.slice(offset, offset + bLen);
        offset += bLen;
        dataBlocks.push(slice);
        ecBlocks.push(rsEncode(slice, ecPerBlock));
      }
    }

    const interleaved = [];
    const maxDataLen = Math.max(...dataBlocks.map((b) => b.length));
    for (let i = 0; i < maxDataLen; i++) {
      for (const b of dataBlocks) if (i < b.length) interleaved.push(b[i]);
    }
    for (let i = 0; i < ecPerBlock; i++) {
      for (const e of ecBlocks) interleaved.push(e[i]);
    }

    return interleaved;
  }

  function bchFormat(mask) {
    // ECC Level M = 00
    const data = mask & 0x7;
    let rem = data << 10;
    const gen = 0x537;
    for (let i = 14; i >= 10; i--) {
      if ((rem >> i) & 1) rem ^= gen << (i - 10);
    }
    return ((data << 10) | rem) ^ 0x5412;
  }

  function bchVersion(version) {
    let rem = version << 12;
    const gen = 0x1f25;
    for (let i = 17; i >= 12; i--) {
      if ((rem >> i) & 1) rem ^= gen << (i - 12);
    }
    return (version << 12) | rem;
  }

  function buildMatrix(text) {
    const bytes = new TextEncoder().encode(text);
    const version = chooseVersion(bytes.length);
    const size = version * 4 + 17;
    const codewords = encodeData(bytes, version);

    const grid = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
    const fixed = Array.from({ length: size }, () => new Uint8Array(size));

    const setFixed = (r, c, v) => {
      if (r >= 0 && r < size && c >= 0 && c < size) {
        grid[r][c] = v ? 1 : 0;
        fixed[r][c] = 1;
      }
    };

    const drawFinder = (r0, c0) => {
      for (let dr = -1; dr <= 7; dr++) {
        for (let dc = -1; dc <= 7; dc++) {
          const r = r0 + dr;
          const c = c0 + dc;
          if (r < 0 || r >= size || c < 0 || c >= size) continue;
          const on =
            dr >= 0 &&
            dr <= 6 &&
            dc >= 0 &&
            dc <= 6 &&
            (dr === 0 || dr === 6 || dc === 0 || dc === 6 || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4));
          setFixed(r, c, on ? 1 : 0);
        }
      }
    };

    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    // Timing patterns
    for (let i = 8; i < size - 8; i++) {
      setFixed(6, i, i % 2 === 0 ? 1 : 0);
      setFixed(i, 6, i % 2 === 0 ? 1 : 0);
    }

    // Dark module
    setFixed(size - 8, 8, 1);

    // Alignment patterns
    const pos = ALIGN_POS[version];
    for (const rCenter of pos) {
      for (const cCenter of pos) {
        if (fixed[rCenter][cCenter]) continue;
        for (let dr = -2; dr <= 2; dr++) {
          for (let dc = -2; dc <= 2; dc++) {
            const on = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
            setFixed(rCenter + dr, cCenter + dc, on ? 1 : 0);
          }
        }
      }
    }

    // Cadangkan area format & version info
    for (let i = 0; i < 9; i++) {
      if (i !== 6) {
        fixed[8][i] = 1;
        fixed[i][8] = 1;
      }
    }
    for (let i = 0; i < 8; i++) {
      fixed[8][size - 1 - i] = 1;
      if (i < 7) fixed[size - 1 - i][8] = 1;
    }

    if (version >= 7) {
      const vBits = bchVersion(version);
      for (let i = 0; i < 18; i++) {
        const bit = (vBits >> i) & 1;
        const r = Math.floor(i / 3);
        const c = size - 11 + (i % 3);
        setFixed(r, c, bit);
        setFixed(c, r, bit);
      }
    }

    // Tempatkan data zigzag
    const allBits = [];
    for (const cw of codewords) {
      for (let b = 7; b >= 0; b--) allBits.push((cw >> b) & 1);
    }

    let bitIdx = 0;
    let dirUp = true;
    for (let col = size - 1; col >= 1; col -= 2) {
      if (col === 6) col--;
      for (let step = 0; step < size; step++) {
        const row = dirUp ? size - 1 - step : step;
        for (const dc of [0, -1]) {
          const c = col + dc;
          if (!fixed[row][c]) {
            grid[row][c] = bitIdx < allBits.length ? allBits[bitIdx++] : 0;
          }
        }
      }
      dirUp = !dirUp;
    }

    const maskFn = [
      (r, c) => (r + c) % 2 === 0,
      (r) => r % 2 === 0,
      (_, c) => c % 3 === 0,
      (r, c) => (r + c) % 3 === 0,
      (r, c) => (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0,
      (r, c) => ((r * c) % 2) + ((r * c) % 3) === 0,
      (r, c) => (((r * c) % 2) + ((r * c) % 3)) % 2 === 0,
      (r, c) => (((r + c) % 2) + ((r * c) % 3)) % 2 === 0,
    ];

    function applyFormat(mat, mask) {
      const fmt = bchFormat(mask);
      // Bit 14 (MSB) -> (8,0) & (size-1,8) ... Bit 0 (LSB) -> (0,8) & (8,size-1)
      for (let i = 0; i <= 5; i++) {
        const bit = (fmt >> (14 - i)) & 1;
        mat[8][i] = bit;
        mat[size - 1 - i][8] = bit;
      }
      mat[8][7] = (fmt >> 8) & 1;
      mat[size - 7][8] = (fmt >> 8) & 1;
      mat[8][8] = (fmt >> 7) & 1;
      mat[8][size - 8] = (fmt >> 7) & 1;
      mat[7][8] = (fmt >> 6) & 1;
      mat[8][size - 7] = (fmt >> 6) & 1;
      for (let i = 0; i <= 5; i++) {
        const bit = (fmt >> (5 - i)) & 1;
        mat[5 - i][8] = bit;
        mat[8][size - 6 + i] = bit;
      }
    }

    function penalty(mat) {
      let score = 0;
      for (let r = 0; r < size; r++) {
        let run = 1;
        for (let c = 1; c < size; c++) {
          if (mat[r][c] === mat[r][c - 1]) {
            run++;
            if (run === 5) score += 3;
            else if (run > 5) score += 1;
          } else run = 1;
        }
      }
      for (let c = 0; c < size; c++) {
        let run = 1;
        for (let r = 1; r < size; r++) {
          if (mat[r][c] === mat[r - 1][c]) {
            run++;
            if (run === 5) score += 3;
            else if (run > 5) score += 1;
          } else run = 1;
        }
      }
      for (let r = 0; r < size - 1; r++) {
        for (let c = 0; c < size - 1; c++) {
          const s = mat[r][c] + mat[r][c + 1] + mat[r + 1][c] + mat[r + 1][c + 1];
          if (s === 0 || s === 4) score += 3;
        }
      }
      return score;
    }

    let bestMat = null;
    let bestScore = Infinity;
    for (let m = 0; m < 8; m++) {
      const cand = grid.map((row) => new Int8Array(row));
      for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
          if (!fixed[r][c] && maskFn[m](r, c)) cand[r][c] ^= 1;
        }
      }
      applyFormat(cand, m);
      const sc = penalty(cand);
      if (sc < bestScore) {
        bestScore = sc;
        bestMat = cand;
      }
    }

    return bestMat;
  }

  function toSvg(text, pxSize = 240, fg = '#4a3f55', bg = '#ffffff') {
    const mat = buildMatrix(text);
    const n = mat.length;
    const quiet = 4;
    const total = n + quiet * 2;
    let rects = '';
    for (let r = 0; r < n; r++) {
      for (let c = 0; c < n; c++) {
        if (mat[r][c] === 1) {
          rects += `<rect x="${c + quiet}" y="${r + quiet}" width="1" height="1" fill="${fg}"/>`;
        }
      }
    }
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${total} ${total}" width="${pxSize}" height="${pxSize}" shape-rendering="crispEdges"><rect width="${total}" height="${total}" fill="${bg}"/>${rects}</svg>`;
  }

  return { buildMatrix, toSvg };
})();
