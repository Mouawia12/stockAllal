/*
 * "تنزيل PDF" des pages d'impression (layouts/print) : le fichier est fait dans le navigateur, sans rien sur le serveur
 * (PHP n'y lance aucun programme) et sans bibliotheque. Charge au premier clic sur #print-pdf.
 *
 * 1. Les pages : le contenu de main.sheet est reparti sur des feuilles de la taille du papier (data-size, data-margin
 *    en mm, comme @page), hors de l'ecran. Un tableau se coupe entre deux lignes et son en-tete revient en haut de
 *    chaque feuille, avec les memes largeurs de colonnes ; une ligne de groupe (break-after: avoid) ou un titre suit la
 *    ligne d'apres ; le reste passe entier a la feuille suivante. En bas, le titre et "n / m", comme a l'impression.
 * 2. Chaque feuille est dessinee par le navigateur lui-meme (SVG foreignObject : l'arabe, les polices, la mise en page,
 *    exactement l'ecran), avec les polices de la page incluses, puis mise en JPEG.
 * 3. Le PDF : une image par page, ecrit ici (PDF 1.4, DCTDecode). Le texte n'y est pas selectionnable.
 * Un navigateur qui refuse de relire le dessin (pas essaye sur Safari / iPhone) : un message dit d'utiliser "Imprimer" puis
 * "Enregistrer en PDF".
 */
(() => {
    const MM = 96 / 25.4;
    const SCALE = 2;
    const QUALITY = 0.8;
    const SIZES = {A4: [210, 297], A5: [148, 210]};
    let fonts = null;

    // une ligne instable : chaque requete a trois essais
    async function get(url, as) {
        for (let i = 0; ; i++) {
            try {
                const res = await fetch(url, {credentials: 'omit'});
                if (!res.ok) throw new Error(res.status);
                return await res[as]();
            } catch (e) {
                if (i >= 2) throw e;
                await new Promise(done => setTimeout(done, 600 * (i + 1)));
            }
        }
    }

    function base64(buffer) {
        const bytes = new Uint8Array(buffer);
        let s = '';
        for (let i = 0; i < bytes.length; i += 0x8000) s += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
        return btoa(s);
    }

    // les polices de la page (Google Fonts), en data: dans le dessin : un SVG en image ne charge rien du dehors.
    // Seulement l'arabe et le latin de base ; sans reseau, le dessin prend les polices du systeme.
    async function fontCss() {
        if (fonts !== null) return fonts;
        const link = document.querySelector('link[rel="stylesheet"][href*="fonts.googleapis.com"]');
        try {
            if (!link) throw new Error('no fonts');
            const css = await get(link.href, 'text');
            const faces = (css.match(/@font-face\s*{[^}]*}/g) || []).filter(f => /unicode-range:[^;]*(U\+0600|U\+0000-00FF)/i.test(f));
            fonts = (await Promise.all(faces.map(async face => {
                const url = face.match(/url\((https:[^)]+)\)/);
                return url ? face.replace(url[0], 'url(data:font/woff2;base64,' + base64(await get(url[1], 'arrayBuffer')) + ')') : '';
            }))).join('\n');
        } catch (e) {
            fonts = '';
        }
        return fonts;
    }

    function geometry(btn) {
        const [name, turn] = (btn.dataset.size || 'A4').split(' ');
        let [w, h] = SIZES[name] || SIZES.A4;
        if (turn === 'landscape') [w, h] = [h, w];
        const [top, side, bottom] = (btn.dataset.margin || '11 12 13').split(' ').map(Number);
        return {w, h, top, side, bottom};
    }

    // ce qui fait la feuille, ici comme dans le dessin (les memes regles des deux cotes : la meme mise en page)
    function pageCss(g) {
        return `
.pdf-host { font: var(--fs)/1.42 var(--font); color: #000; }
.pdf-page { position: relative; width: ${g.w}mm; height: ${g.h}mm; padding: ${g.top}mm ${g.side}mm ${g.bottom}mm; box-sizing: border-box; background: #fff; overflow: hidden; }
.pdf-page > .sheet.pdf-body { width: auto !important; height: 100%; min-height: 0 !important; margin: 0 !important; padding: 0 !important; box-shadow: none !important; overflow: hidden !important; background: none; }
.pdf-page.pdf-measure, .pdf-page.pdf-measure > .sheet.pdf-body { height: auto; }
.pdf-page .doc-title { max-width: 55% !important; }
.pdf-page .noprint { display: none !important; }
.pdf-foot { position: absolute; left: ${g.side}mm; right: ${g.side}mm; bottom: 0; height: ${g.bottom}mm; display: flex; align-items: center; justify-content: space-between; gap: 6mm; font: 7.5pt "Segoe UI", Tahoma, Arial, sans-serif; color: #444; }
`;
    }

    // les largeurs des colonnes, d'apres la ligne la plus complete ; une colonne cachee (.noprint : une case qui ne sert
    // qu'a l'ecran) n'en est pas une, et une cellule qui s'etendait dessus est ramenee aux colonnes du papier
    function measureTable(table) {
        const shown = cell => getComputedStyle(cell).display !== 'none';
        let best = null;
        for (const row of table.rows) {
            const cells = [...row.cells].filter(shown);
            if (cells.some(c => c.colSpan > 1)) continue;
            if (!best || cells.length > best.length) best = cells;
        }
        if (best) {
            for (const row of table.rows) {
                for (const cell of row.cells) if (cell.colSpan > best.length) cell.colSpan = best.length;
            }
        }
        return {width: table.getBoundingClientRect().width, cols: best ? best.map(c => c.getBoundingClientRect().width) : null};
    }

    // la coquille d'un conteneur sur une nouvelle feuille : un tableau garde son en-tete et ses largeurs
    function shell(node, tables) {
        const copy = node.cloneNode(false);
        if (node.tagName === 'TABLE') {
            const size = tables.get(node);
            for (const part of node.children) {
                if (part.tagName === 'CAPTION' || part.tagName === 'THEAD') copy.append(part.cloneNode(true));
            }
            if (size && size.cols) {
                const group = document.createElement('colgroup');
                size.cols.forEach(w => { const col = document.createElement('col'); col.style.width = w + 'px'; group.append(col); });
                copy.prepend(group);
                copy.style.tableLayout = 'fixed';
                copy.style.width = size.width + 'px';
            }
        }
        return copy;
    }

    // ce que l'on pose une a une : les lignes d'un tableau, les enfants d'un grand bloc, sinon le bloc entier
    function atoms(parent, path, limit, tables, out) {
        for (const node of parent.childNodes) {
            if (node.nodeType === 3) {
                if (node.textContent.trim()) out.push({node, path});
                continue;
            }
            if (node.nodeType !== 1) continue;
            const style = getComputedStyle(node);
            if (style.display === 'none') continue;
            if (node.tagName === 'TABLE' && node.tBodies.length) {
                tables.set(node, measureTable(node));
                for (const part of node.children) {
                    if (part.tagName === 'TBODY' || part.tagName === 'TFOOT') {
                        for (const row of part.children) {
                            // une ligne retiree du papier (.noprint : une quantite mise a 0, par exemple) n'y va pas
                            const look = getComputedStyle(row);
                            if (look.display !== 'none') out.push({node: row, path: [...path, node, part], keep: look.breakAfter === 'avoid'});
                        }
                    }
                }
                continue;
            }
            const tall = node.getBoundingClientRect().height > limit * 0.5;
            if (tall && style.display === 'block' && node.children.length > 1) {
                atoms(node, [...path, node], limit, tables, out);
                continue;
            }
            out.push({node, path, keep: /^H[1-4]$/.test(node.tagName) || style.breakAfter === 'avoid'});
        }
        return out;
    }

    function paginate(sheet, g, host) {
        const measure = document.createElement('div');
        measure.className = 'pdf-page pdf-measure';
        const all = document.createElement('div');
        all.className = 'sheet pdf-body';
        for (const child of sheet.childNodes) all.append(child.cloneNode(true));
        measure.append(all);
        host.append(measure);
        const limit = (g.h - g.top - g.bottom) * MM;
        const tables = new Map();
        const list = atoms(all, [], limit, tables, []);

        const pages = [];
        let body = null;
        let open = [];   // [source, copy] des conteneurs ouverts sur la feuille, du plus haut au plus bas
        let placed = []; // ce qui est deja pose sur la feuille : [atome, copie]
        const fresh = () => {
            const page = document.createElement('div');
            page.className = 'pdf-page';
            body = document.createElement('div');
            body.className = 'sheet pdf-body';
            const foot = document.createElement('div');
            foot.className = 'pdf-foot';
            foot.innerHTML = '<span></span><span class="n"></span>';
            foot.firstChild.textContent = host.dataset.title || '';
            page.append(body, foot);
            host.append(page);
            pages.push(page);
            open = [];
            placed = [];
        };
        const fits = () => body.scrollHeight <= body.clientHeight + 1;
        const into = path => {
            let i = 0;
            while (i < open.length && i < path.length && open[i][0] === path[i]) i++;
            open.length = i;
            let parent = i ? open[i - 1][1] : body;
            for (; i < path.length; i++) {
                const copy = shell(path[i], tables);
                parent.append(copy);
                open.push([path[i], copy]);
                parent = copy;
            }
            return parent;
        };
        // un conteneur reste vide (un tableau sans ligne) quand ce qu'il attendait passe a la feuille suivante
        const prune = node => {
            while (node && node !== body) {
                const parent = node.parentNode;
                const rows = node.tagName === 'TABLE' ? node.querySelectorAll('tbody > tr, tfoot > tr').length : node.childNodes.length;
                if (rows > 0) break;
                node.remove();
                open = open.filter(([, copy]) => copy !== node);
                node = parent;
            }
        };
        const put = atom => {
            const copy = atom.node.cloneNode(true);
            into(atom.path).append(copy);
            placed.push([atom, copy]);
            return copy;
        };

        fresh();
        for (const atom of list) {
            const copy = put(atom);
            if (fits() || placed.length === 1) continue;
            // trop haut ici : il passe a la feuille suivante, avec la ligne de groupe ou le titre qui le precede
            const moving = [atom];
            copy.remove();
            placed.pop();
            prune(open.length ? open[open.length - 1][1] : null);
            while (placed.length > 1 && placed[placed.length - 1][0].keep) {
                const [prev, prevCopy] = placed.pop();
                const parent = prevCopy.parentNode;
                prevCopy.remove();
                prune(parent);
                moving.unshift(prev);
            }
            fresh();
            moving.forEach(put);
        }
        measure.remove();
        pages.forEach((page, i) => { page.querySelector('.pdf-foot .n').textContent = (i + 1) + ' / ' + pages.length; });
        return pages;
    }

    function escapeXml(s) {
        return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    async function draw(page, g, css) {
        const w = g.w * MM;
        const h = g.h * MM;
        const xml = new XMLSerializer().serializeToString(page);
        const root = document.documentElement;
        const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + w + '" height="' + h + '"><foreignObject x="0" y="0" width="100%" height="100%">'
            + '<div xmlns="http://www.w3.org/1999/xhtml" class="pdf-host" dir="' + root.dir + '" lang="' + root.lang + '"><style>' + escapeXml(css) + '</style>' + xml + '</div>'
            + '</foreignObject></svg>';
        const img = new Image();
        img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(w * SCALE);
        canvas.height = Math.round(h * SCALE);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((done, fail) => {
            try {
                canvas.toBlob(b => (b ? done(b) : fail(new Error('toBlob'))), 'image/jpeg', QUALITY);
            } catch (e) {
                fail(e);
            }
        });
        return {jpg: new Uint8Array(await blob.arrayBuffer()), w: canvas.width, h: canvas.height};
    }

    // PDF 1.4 : un catalogue, la liste des pages, puis pour chaque page son objet, son contenu et son image JPEG
    function pdf(images, g) {
        const wPt = (g.w * 72 / 25.4).toFixed(2);
        const hPt = (g.h * 72 / 25.4).toFixed(2);
        const enc = new TextEncoder();
        const chunks = [];
        const offsets = [];
        let length = 0;
        const push = data => {
            const bytes = typeof data === 'string' ? enc.encode(data) : data;
            chunks.push(bytes);
            length += bytes.length;
        };
        const obj = (n, body) => {
            offsets[n] = length;
            push(n + ' 0 obj\n');
            body();
            push('\nendobj\n');
        };
        push('%PDF-1.4\n%âãÏÓ\n');
        obj(1, () => push('<< /Type /Catalog /Pages 2 0 R >>'));
        obj(2, () => push('<< /Type /Pages /Count ' + images.length + ' /Kids [' + images.map((_, i) => (3 + 3 * i) + ' 0 R').join(' ') + '] >>'));
        images.forEach((img, i) => {
            const page = 3 + 3 * i;
            const content = 'q ' + wPt + ' 0 0 ' + hPt + ' 0 0 cm /I' + i + ' Do Q';
            obj(page, () => push('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + wPt + ' ' + hPt + '] /Resources << /XObject << /I' + i + ' ' + (page + 2) + ' 0 R >> >> /Contents ' + (page + 1) + ' 0 R >>'));
            obj(page + 1, () => push('<< /Length ' + content.length + ' >>\nstream\n' + content + '\nendstream'));
            obj(page + 2, () => {
                push('<< /Type /XObject /Subtype /Image /Width ' + img.w + ' /Height ' + img.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + img.jpg.length + ' >>\nstream\n');
                push(img.jpg);
                push('\nendstream');
            });
        });
        const size = 3 + 3 * images.length;
        const xref = length;
        let table = 'xref\n0 ' + size + '\n0000000000 65535 f \n';
        for (let n = 1; n < size; n++) table += String(offsets[n]).padStart(10, '0') + ' 00000 n \n';
        push(table + 'trailer\n<< /Size ' + size + ' /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF\n');
        return new Blob(chunks, {type: 'application/pdf'});
    }

    // le fichier : toutes les feuilles, sans le telecharger (build) ; progress(n, total) a chaque feuille dessinee,
    // drawn(jpeg) avec chacune (pour la voir sans ouvrir le PDF)
    async function build(btn, progress = () => {}, drawn = () => {}) {
        const g = geometry(btn);
        const style = document.createElement('style');
        style.textContent = pageCss(g);
        document.head.append(style);
        const host = document.createElement('div');
        host.className = 'pdf-host';
        host.dataset.title = btn.dataset.title || document.title;
        host.style.cssText = 'position: fixed; top: 0; left: -100000px;';
        document.body.append(host);
        try {
            await Promise.race([document.fonts.ready, new Promise(done => setTimeout(done, 3000))]);
            const css = [...document.querySelectorAll('style')].map(s => s.textContent).join('\n') + '\n' + await fontCss();
            const pages = paginate(document.querySelector('main.sheet'), g, host);
            const images = [];
            for (let i = 0; i < pages.length; i++) {
                progress(i + 1, pages.length);
                images.push(await draw(pages[i], g, css));
                drawn(images[i].jpg);
            }
            return pdf(images, g);
        } finally {
            host.remove();
            style.remove();
        }
    }

    async function run(btn) {
        if (btn.disabled) return;
        const label = btn.querySelector('.label');
        const before = label.textContent;
        const note = document.getElementById('pdf-note');
        const texts = JSON.parse(btn.dataset.texts);
        btn.disabled = true;
        note.hidden = true;
        try {
            const blob = await build(btn, (n, total) => { label.textContent = texts.busy.replace(':page', n).replace(':pages', total); });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = (btn.dataset.name || 'document').replace(/[\\/:*?"<>|]+/g, ' ').trim() + '.pdf';
            document.body.append(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 60000);
        } catch (e) {
            note.textContent = texts.failed;
            note.hidden = false;
        } finally {
            label.textContent = before;
            btn.disabled = false;
        }
    }

    window.printPdf = {run, build};
})();
