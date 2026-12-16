(() => {
  const script = document.currentScript;
  const site = new URL('./', script.src);
  const types = {lightnovels:['light-novel','lightnovel.json'],webnovels:['web-novel','webnovel.json'],manga:['manga','manga.json']};
  const current = decodeURIComponent(location.pathname);
  const base = decodeURIComponent(site.pathname);
  if (!current.startsWith(base)) return;
  const parts = current.slice(base.length).split('/').filter(Boolean);
  const [folder,slug,page] = parts;
  if (!types[folder] || !slug || parts.length > 3 || (page && page !== 'index.html')) return;
  const [type,catalogue] = types[folder];
  async function track() {
    try {
      const response = await fetch(new URL(folder+'/'+catalogue,site), {cache:'no-store'});
      if (!response.ok) return;
      const works = await response.json();
      const work = works.find(item => item.link.replace(/^\/+|\/+$/g,'') === slug);
      if (!work) return;
      await fetch(new URL('api/log/view.php',site), {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({id:slug,type,title:work.title,image:new URL(folder+'/'+work.image,site).pathname,link:new URL(folder+'/'+work.link,site).pathname})});
    } catch { /* A counting failure must never block access to an artwork. */ }
  }
  track();
})();
