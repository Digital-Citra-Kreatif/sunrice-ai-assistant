import{j as a,u as e}from"./ui-CuxGDbl5.js";import{c as i}from"./createLucideIcon-CxmBT8UH.js";const s={name:"triangle-exclamation-point",size:24,node:[["path",{d:"m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3",key:"wmoenq"}],["path",{d:"M12 9v4",key:"juzpu7"}],["path",{d:"M12 17h.01",key:"p32p05"}]],aliases:["alert-triangle","triangle-alert"]},t=i(s);function r({id:i,label:s,help:t,error:r,children:l}){/* @__PURE__ */
return a.jsxs("div",{className:"aia:grid aia:min-w-0 aia:content-start aia:gap-2",children:[
/* @__PURE__ */a.jsx(e.Label,{htmlFor:i,children:s}),l,t&&/* @__PURE__ */a.jsx("p",{className:"aia:text-sm aia:text-muted-foreground",children:t}),
/* @__PURE__ */a.jsx(n,{message:r})]})}function n({message:e}){return e?/* @__PURE__ */a.jsx("p",{role:"alert",className:"aia:text-sm aia:text-destructive",children:e}):null}function l({id:i,label:s,help:t,checked:r,disabled:n,onChange:l}){/* @__PURE__ */
return a.jsxs("div",{className:"aia:flex aia:items-start aia:gap-3",children:[
/* @__PURE__ */a.jsx(e.Switch,{id:i,checked:r,disabled:n,onCheckedChange:l}),
/* @__PURE__ */a.jsxs("div",{className:"aia:grid aia:min-w-0 aia:gap-0.5",children:[
/* @__PURE__ */a.jsx(e.Label,{htmlFor:i,className:"aia:font-normal",children:s}),t&&/* @__PURE__ */a.jsx("p",{className:"aia:text-[13px] aia:text-muted-foreground",children:t})]})]})}function d({children:e}){/* @__PURE__ */
return a.jsxs("div",{role:"status",className:"aia:flex aia:items-start aia:gap-2 aia:rounded-md aia:bg-amber-500/10 aia:p-3 aia:text-sm aia:text-amber-800 aia:dark:text-amber-300",children:[
/* @__PURE__ */a.jsx(t,{"aria-hidden":"true",className:"aia:mt-0.5 aia:size-4 aia:shrink-0"}),
/* @__PURE__ */a.jsx("div",{className:"aia:min-w-0",children:e})]})}export{l as C,r as F,n as P,d as W};
