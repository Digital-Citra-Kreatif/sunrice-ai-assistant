function i(){const i=globalThis.Sunrice;if(!i)throw new Error("[sunrice] This script runs outside the Sunrice admin panel (window.Sunrice is missing).");return i}function s(s,t={}){return i().t(s,t)}function t(s=""){return i().adminUrl(s)}!function(s){const t=i();if(3!==t.version)throw new Error(`[sunrice] This plugin was built for admin runtime 3, but the panel runs ${t.version}. Rebuild it with a matching @imajiner/admin-sdk.`);for(const[i,n]of Object.entries(s.pages??{}))t.registerPage(i,n);for(const[i,n]of Object.entries(s.lazyPages??{}))t.registerPageLoader(i,n)}({lazyPages:{"AiAssistant/Chat":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./createLucideIcon-CxmBT8UH.js","./ChangeCard-DMyDJd80.js","./lib-CewQxJSn.js","./x-DW29TJ8C.js"]), import("./mermaid-SBLELC7C-DtW1mRld.js")).then(i=>i.C),"AiAssistant/Log":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./ChangeCard-DMyDJd80.js","./createLucideIcon-CxmBT8UH.js","./lib-CewQxJSn.js","./log-BKoLq61h.js"]), import("./Log-3aPycfvP.js")),"AiAssistant/Logs":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./lib-CewQxJSn.js","./log-BKoLq61h.js","./createLucideIcon-CxmBT8UH.js","./x-DW29TJ8C.js"]), import("./Logs-J4tJCjHv.js")),"AiAssistant/Private":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js"]), import("./Private-ZU70pBQB.js")),"AiAssistant/Usage":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./lib-CewQxJSn.js"]), import("./Usage-CHqFC1o5.js"))}});export{t as a,s as t};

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
