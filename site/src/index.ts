// MageKwik FitCheck page on magekwik.com/fitcheck. Static files come from ./public;
// this Worker only redirects the short documentation links printed in every FitCheck finding.
const DOCS = "https://github.com/magekwik/fitcheck/blob/main/docs";
const RAW = "https://raw.githubusercontent.com/magekwik/fitcheck/main/docs";

interface Env { ASSETS: Fetcher }

export default {
  async fetch(request: Request, env: Env): Promise<Response> {
    const url = new URL(request.url);
    const path = url.pathname.replace(/\/+$/, "");

    if (path === "/fitcheck") {
      if (url.pathname !== "/fitcheck") return Response.redirect(`${url.origin}/fitcheck${url.search}`, 301);
      return env.ASSETS.fetch(new Request(`${url.origin}/fitcheck/index.html`, request));
    }
    const rule = path.match(/^\/fitcheck\/(MK\d{3}|DATA|CONFIG)$/i);
    if (rule) return Response.redirect(`${DOCS}/checks/${rule[1].toUpperCase()}.md`, 302);
    if (/^\/fitcheck\/(data|config)$/i.test(path)) return Response.redirect(`${DOCS}/checks/${path.split("/").pop()!.toUpperCase()}.md`, 302);
    if (path === "/fitcheck/setup") return Response.redirect(`${DOCS}/setup.md`, 302);
    if (path === "/fitcheck/schema/report-1.json") return Response.redirect(`${RAW}/report.schema.json`, 302);
    if (path.startsWith("/fitcheck/assets/")) return env.ASSETS.fetch(request);
    return Response.redirect(`${url.origin}/fitcheck`, 302);
  },
};
