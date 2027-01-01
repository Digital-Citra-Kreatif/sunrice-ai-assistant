import{u as a,j as e}from"./ui-CuxGDbl5.js";import{r as s}from"./react-BTxj7L55.js";import{t as i,a as r}from"./admin-SzE3U27n.js";import{C as l}from"./ChangeCard-BwunVL6B.js";import{l as t}from"./lib-Cfgu8B-C.js";import{S as n,d as o}from"./log-BpOAfZwM.js";function d({request:d,changes:h}){const f=i("Request #:id",{id:d.id}),p=r("ai-assistant/logs");return a.useBreadcrumbs([{label:i("AI assistant"),href:r("ai-assistant")},{label:i("Log"),href:p},{label:f}]),/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */e.jsx(s.Head,{title:f}),
/* @__PURE__ */e.jsx(a.PageHeader,{title:f,back:{href:p,label:i("Back to the log")},description:i("Secrets in prompts and replies are masked before they are stored."),children:/* @__PURE__ */e.jsx(n,{status:d.status})}),
/* @__PURE__ */e.jsxs("div",{className:"aia:grid aia:items-start aia:gap-6 aia:lg:grid-cols-[minmax(0,1fr)_18rem]",children:[
/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:min-w-0 aia:flex-col aia:gap-6",children:[
/* @__PURE__ */e.jsx(c,{title:i("Prompt"),children:d.prompt||"—"}),
/* @__PURE__ */e.jsx(c,{title:i("Answer"),note:d.reason!==d.response?d.reason:null,children:d.response||i("No answer.")}),h.length>0&&/* @__PURE__ */e.jsxs("section",{className:"aia:flex aia:flex-col aia:gap-3",children:[
/* @__PURE__ */e.jsx("h2",{className:"aia:text-base aia:font-medium",children:i("Changes")}),h.map(a=>/* @__PURE__ */e.jsx(l,{change:a,compact:!0},a.id))]}),
/* @__PURE__ */e.jsx(a.CollapsibleCard,{title:i("For developers"),defaultOpen:!1,children:/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-5 aia:text-sm",children:[
/* @__PURE__ */e.jsx(m,{wide:!0,facts:[[i("Provider"),d.provider],[i("Model"),d.model],[i("Asked for"),d.requested_model],[i("Fallback"),d.fallback?i("yes, #:n in the chain",{n:d.fallback}):i("no")],[i("Conversation"),d.conversation_id],[i("Browser"),d.user_agent]]}),d.error&&/* @__PURE__ */e.jsx(x,{title:i("Error"),children:d.error}),d.tool_calls.length>0&&/* @__PURE__ */e.jsx(x,{title:i("Tool calls"),children:JSON.stringify(d.tool_calls,null,2)})]})})]}),
/* @__PURE__ */e.jsxs(a.Card,{children:[
/* @__PURE__ */e.jsx(a.CardHeader,{children:/* @__PURE__ */e.jsx(a.CardTitle,{children:i("Details")})}),
/* @__PURE__ */e.jsx(a.CardContent,{children:/* @__PURE__ */e.jsx(m,{facts:[[i("Admin"),d.user],[i("When"),a.formatDateTime(d.created_at)],[i("IP address"),d.ip],[i("Tokens in / out"),`${d.tokens_in.toLocaleString(t())} / ${d.tokens_out.toLocaleString(t())}`],[i("Duration"),o(d.latency_ms)]]})})]})]})]})}function c({title:s,note:i,children:r}){/* @__PURE__ */
return e.jsxs(a.Card,{children:[
/* @__PURE__ */e.jsx(a.CardHeader,{children:/* @__PURE__ */e.jsx(a.CardTitle,{children:s})}),
/* @__PURE__ */e.jsxs(a.CardContent,{className:"aia:flex aia:flex-col aia:gap-3 aia:text-sm",children:[i&&/* @__PURE__ */e.jsx("p",{className:"aia:text-muted-foreground",children:i}),
/* @__PURE__ */e.jsx("p",{className:"aia:whitespace-pre-wrap aia:[overflow-wrap:anywhere]",children:r})]})]})}function m({facts:a,wide:s=!1}){/* @__PURE__ */
return e.jsx("dl",{className:"aia:grid aia:gap-3 aia:text-sm "+(s?"aia:sm:grid-cols-[10rem_minmax(0,1fr)]":""),children:a.map(([a,i])=>/* @__PURE__ */e.jsxs("div",{className:s?"aia:contents":"",children:[
/* @__PURE__ */e.jsx("dt",{className:"aia:text-muted-foreground",children:a}),
/* @__PURE__ */e.jsx("dd",{className:"aia:[overflow-wrap:anywhere] "+(s?"aia:font-mono aia:text-xs aia:leading-5":"aia:tabular-nums"),children:i||"—"})]},a))})}function x({title:a,children:s}){/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:mb-1 aia:text-muted-foreground",children:a}),
/* @__PURE__ */e.jsx("pre",{tabIndex:0,"aria-label":a,className:"aia:max-h-72 aia:overflow-auto aia:rounded-md aia:border aia:border-border aia:bg-muted/60 aia:p-3 aia:font-mono aia:text-xs aia:whitespace-pre-wrap aia:[overflow-wrap:anywhere]",children:s})]})}export{d as default};
