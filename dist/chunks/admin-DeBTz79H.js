function i(){const i=globalThis.Sunrice;if(!i)throw new Error("[sunrice] This script runs outside the Sunrice admin panel (window.Sunrice is missing).");return i}function n(n,s={}){return i().t(n,s)}function s(n=""){return i().adminUrl(n)}!function(n){const s=i();if(3!==s.version)throw new Error(`[sunrice] This plugin was built for admin runtime 3, but the panel runs ${s.version}. Rebuild it with a matching @imajiner/admin-sdk.`);for(const[i,r]of Object.entries(n.pages??{}))s.registerPage(i,r);for(const[i,r]of Object.entries(n.lazyPages??{}))s.registerPageLoader(i,r)}({lazyPages:{"AiAssistant/Chat":()=>(__sunricePreload(["./lib-DaNu256H.js","./ChangeCard-a-fqjr0P.js"]), import("./mermaid-SBLELC7C-flqOSGJ1.js")).then(i=>i.C),"AiAssistant/Logs":()=>(__sunricePreload(["./lib-DaNu256H.js","./ChangeCard-a-fqjr0P.js"]), import("./Logs-Cuigp_jL.js")),"AiAssistant/Usage":()=>(__sunricePreload(["./lib-DaNu256H.js"]), import("./Usage-DQYDm0WL.js"))}});export{s as a,n as t};

function __sunricePreload(files) {
    if (typeof document === 'undefined') return;
    for (const file of files) {
        const href = new URL(file, import.meta.url).href;
        if (document.querySelector('link[rel="modulepreload"][href="' + CSS.escape(href) + '"]')) continue;
        const link = document.createElement('link');
        link.rel = 'modulepreload';
        link.href = href;
        document.head.appendChild(link);
    }
}
