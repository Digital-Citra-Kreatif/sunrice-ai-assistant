function i(){const i=globalThis.Sunrice;if(!i)throw new Error("[sunrice] This script runs outside the Sunrice admin panel (window.Sunrice is missing).");return i}function s(s,t={}){return i().t(s,t)}function t(s=""){return i().adminUrl(s)}!function(s){const t=i();if(3!==t.version)throw new Error(`[sunrice] This plugin was built for admin runtime 3, but the panel runs ${t.version}. Rebuild it with a matching @imajiner/admin-sdk.`);for(const[i,r]of Object.entries(s.pages??{}))t.registerPage(i,r);for(const[i,r]of Object.entries(s.lazyPages??{}))t.registerPageLoader(i,r)}({lazyPages:{"AiAssistant/Chat":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./createLucideIcon-CxmBT8UH.js","./ChangeCard-DLmUe1gI.js","./lib-CFvdXzYg.js"]), import("./mermaid-SBLELC7C-DjOwdxVU.js")).then(i=>i.C),"AiAssistant/Logs":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./createLucideIcon-CxmBT8UH.js","./ChangeCard-DLmUe1gI.js","./lib-CFvdXzYg.js"]), import("./Logs-CFlXpAmh.js")),"AiAssistant/Private":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js"]), import("./Private-C2CyVAUB.js")),"AiAssistant/Usage":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./lib-CFvdXzYg.js"]), import("./Usage-BcY83cvo.js")),"AiCustomers/Private":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js"]), import("./Private-C2CyVAUB.js")),"AiCustomers/Settings":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./react-BTxj7L55.js","./form-CB8-eVvo.js","./createLucideIcon-CxmBT8UH.js"]), import("./Settings-BCo4bsCw.js")),"AiCustomers/Workspaces":()=>(__sunricePreload(["./ui-CuxGDbl5.js","./createLucideIcon-CxmBT8UH.js","./react-BTxj7L55.js","./form-CB8-eVvo.js"]), import("./Workspaces-1BOjMkWJ.js"))}});export{t as a,s as t};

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
