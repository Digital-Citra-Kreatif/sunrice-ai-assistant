function s(){const s=globalThis.Sunrice;if(!s)throw new Error("[sunrice] This script runs outside the Sunrice admin panel (window.Sunrice is missing).");return s}function i(i,t={}){return s().t(i,t)}function t(i=""){return s().adminUrl(i)}!function(i){const t=s();if(3!==t.version)throw new Error(`[sunrice] This plugin was built for admin runtime 3, but the panel runs ${t.version}. Rebuild it with a matching @imajiner/admin-sdk.`);for(const[s,r]of Object.entries(i.pages??{}))t.registerPage(s,r);for(const[s,r]of Object.entries(i.lazyPages??{}))t.registerPageLoader(s,r)}({lazyPages:{"AiAssistant/Chat":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./createLucideIcon-CxmBT8UH.js","./ChangeCard-ClYBaea_.js","./lib-mE-g-P90.js"]), import("./mermaid-SBLELC7C-DShUqQUd.js")).then(s=>s.C),"AiAssistant/Logs":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./createLucideIcon-CxmBT8UH.js","./ChangeCard-ClYBaea_.js","./lib-mE-g-P90.js"]), import("./Logs-FwoeqGz5.js")),"AiAssistant/Private":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js"]), import("./Private-225d-kOp.js")),"AiAssistant/Usage":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./lib-mE-g-P90.js"]), import("./Usage-BzqAhPX8.js")),"AiCustomers/Private":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js"]), import("./Private-225d-kOp.js")),"AiCustomers/Settings":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./form-CB8-eVvo.js","./createLucideIcon-CxmBT8UH.js"]), import("./Settings-e39EDqmn.js")),"AiCustomers/Usage":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js"]), import("./Usage-fNOns5XN.js")),"AiCustomers/Workspaces":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js","./react-BTxj7L55.js","./form-CB8-eVvo.js"]), import("./Workspaces-Cr6VUqPB.js"))}});export{t as a,i as t};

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
