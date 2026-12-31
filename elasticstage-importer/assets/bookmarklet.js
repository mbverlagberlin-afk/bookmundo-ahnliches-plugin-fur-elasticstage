(async () => {
	if (!/(^|\.)elasticstage\.com$/.test(location.hostname)) {
		alert('Bitte zuerst deine Seite auf elasticstage.com öffnen.');
		return;
	}
	const read = (doc, url, artist) => {
		const meta = (n) => doc.querySelector('meta[property="' + n + '"],meta[name="' + n + '"]')?.content || '';
		const walk = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
		const text = [];
		while (walk.nextNode()) {
			const t = walk.currentNode.data.trim();
			if (t && !walk.currentNode.parentElement.closest('script,style,noscript,template')) {
				text.push(t);
			}
		}
		return { url, artist, title: meta('og:title') || doc.title, image: meta('og:image'), desc: meta('og:description'), text: text.join('\n').slice(0, 6000), ld: [...doc.querySelectorAll('script[type="application/ld+json"]')].map((s) => s.textContent) };
	};
	const clean = (p) => p.replace(/^\/[a-z]{2}(-[a-z]{2})?(?=\/(?!releases\/)[^/])/i, '').replace(/\/$/, '');
	const page = clean(location.pathname).split('/')[1];
	const name = (t) => t.replace(/\s*[-–|]\s*elasticStage\s*$/i, '').trim();
	const out = [];
	if (/\/releases\/[^/]+/.test(location.pathname)) {
		const link = [...document.querySelectorAll('a[href]')].find((a) => clean(a.pathname) === '/' + page && a.textContent.trim());
		/* Titel und Cover aus der sichtbaren Seite, da die Seite ohne Neuladen gewechselt haben kann. */
		const res = await fetch(location.pathname).then((r) => (r.ok ? r.text() : '')).catch(() => '');
		const fresh = read(new DOMParser().parseFromString(res || '<title></title>', 'text/html'), '', '');
		const live = read(document, location.origin + location.pathname, link ? link.textContent.trim() : '');
		out.push({ ...live, artist: '', page: live.artist, title: fresh.title || live.title, image: fresh.image || live.image, desc: fresh.desc || live.desc, ld: fresh.ld });
	} else {
		const paths = [...new Set([...document.querySelectorAll('a[href]')].map((a) => clean(a.pathname)).filter((p) => p.startsWith('/' + page + '/releases/')))];
		if (!paths.length) {
			alert('Keine Releases gefunden. Bitte ganz nach unten scrollen oder ein einzelnes Release öffnen und noch einmal klicken.');
			return;
		}
		for (const p of paths) {
			const res = await fetch(p);
			if (res.ok) {
				out.push(read(new DOMParser().parseFromString(await res.text(), 'text/html'), location.origin + p, ''));
				out[out.length - 1].page = name(document.title);
			}
		}
	}
	location.href = '__ADMIN__#esi=' + encodeURIComponent(JSON.stringify(out));
})();
