import{u as a,j as e}from"./ui-CuxGDbl5.js";import{r as t,C as s}from"./ChangeCard-HkQqeb-e.js";import{R as i}from"./createLucideIcon-CxmBT8UH.js";import{a as l,t as r}from"./admin-cWjHlSND.js";import{l as n,c as o,r as d}from"./lib-CXMBjJwt.js";const c={ok:{label:"Answered",variant:"secondary"},error:{label:"Error",variant:"destructive"},stopped:{label:"Stopped",variant:"outline"},refused:{label:"Refused",variant:"outline"},blocked:{label:"Blocked",variant:"outline"},pending:{label:"Pending",variant:"outline"}},u="__all";function m({filters:s,requests:m,users:j,models:b,keepDays:v}){a.useBreadcrumbs([{label:r("AI assistant"),href:l("ai-assistant")},{label:r("Log")}]);const[f,w]=i.useState(s.search??""),[N,k]=i.useState(null),y=a=>{const e=Object.fromEntries(Object.entries({...s,...a}).filter(([,a])=>void 0!==a&&""!==a&&a!==u));t.router.get(l("ai-assistant/logs"),e,{preserveState:!0,preserveScroll:!0,replace:!0})},C=async a=>k(await d(l(`ai-assistant/logs/${a}`)));/* @__PURE__ */
return e.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */e.jsx(a.PageHeader,{title:r("AI assistant log"),description:v?r("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.",{days:v}):r("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used."),menu:[{label:r("Usage"),href:l("ai-assistant/usage")},{label:r("Open the assistant"),href:l("ai-assistant")}]}),
/* @__PURE__ */e.jsx(a.Card,{children:/* @__PURE__ */e.jsxs(a.CardContent,{children:[
/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3",children:[
/* @__PURE__ */e.jsx("form",{onSubmit:a=>{a.preventDefault(),y({search:f,page:1})},children:/* @__PURE__ */e.jsx(a.Input,{value:f,onChange:a=>w(a.target.value),placeholder:r("Search prompts, replies, IP"),className:"aia:w-64 aia:max-w-full"})}),
/* @__PURE__ */e.jsx(h,{label:r("Status"),value:s.status,onChange:a=>y({status:a,page:1}),options:Object.entries(c).map(([a,e])=>({value:a,label:r(e.label)}))}),
/* @__PURE__ */e.jsx(h,{label:r("Admin"),value:s.user?String(s.user):void 0,onChange:a=>y({user:a?Number(a):void 0,page:1}),options:j.map(a=>({value:String(a.id),label:a.name}))}),
/* @__PURE__ */e.jsx(h,{label:r("Model"),value:s.model,onChange:a=>y({model:a,page:1}),options:b.map(a=>({value:a,label:a}))}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":r("From"),value:s.from??"",onChange:a=>y({from:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":r("Until"),value:s.to??"",onChange:a=>y({to:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("span",{className:"aia:ml-auto aia:text-sm aia:text-muted-foreground",children:r(":count requests",{count:m.total})})]}),
/* @__PURE__ */e.jsxs("ul",{className:"aia:divide-y aia:divide-border aia:border-t aia:border-border aia:lg:hidden",children:[0===m.data.length&&/* @__PURE__ */e.jsx("li",{className:"aia:py-10 aia:text-center aia:text-sm aia:text-muted-foreground",children:r("Nothing logged yet.")}),m.data.map(a=>/* @__PURE__ */e.jsx("li",{children:/* @__PURE__ */e.jsxs("button",{type:"button",onClick:()=>C(a.id),className:"aia:flex aia:w-full aia:flex-col aia:gap-1.5 aia:py-3 aia:text-left aia:text-sm",children:[
/* @__PURE__ */e.jsxs("span",{className:"aia:flex aia:w-full aia:items-start aia:justify-between aia:gap-3",children:[
/* @__PURE__ */e.jsx("span",{className:"aia:line-clamp-2 aia:min-w-0 aia:font-medium aia:[overflow-wrap:anywhere]",children:a.prompt||"—"}),
/* @__PURE__ */e.jsx(p,{status:a.status})]}),a.error&&/* @__PURE__ */e.jsx("span",{className:"aia:line-clamp-2 aia:text-xs aia:text-destructive aia:[overflow-wrap:anywhere]",children:a.error}),
/* @__PURE__ */e.jsx("span",{className:"aia:text-xs aia:text-muted-foreground aia:[overflow-wrap:anywhere]",children:[a.user??"—",new Date(a.created_at).toLocaleString(n(),{dateStyle:"medium",timeStyle:"short"}),`${o(a.tokens_in)} / ${o(a.tokens_out)} ${r("tokens")}`].join(" · ")})]})},a.id))]}),
/* @__PURE__ */e.jsx("div",{className:"aia:hidden aia:w-full aia:overflow-x-auto aia:lg:block",children:/* @__PURE__ */e.jsxs(a.Table,{className:"aia:w-full aia:min-w-[880px] aia:table-fixed",children:[
/* @__PURE__ */e.jsx(a.TableHeader,{children:/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[115px]",children:r("When")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[140px]",children:r("Admin")}),
/* @__PURE__ */e.jsx(a.TableHead,{children:r("Prompt")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[95px]",children:r("Status")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[165px]",children:r("Model")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[110px] aia:text-right",children:r("Tokens")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[68px] aia:text-right",children:r("Duration")})]})}),
/* @__PURE__ */e.jsxs(a.TableBody,{children:[0===m.data.length&&/* @__PURE__ */e.jsx(a.TableRow,{children:/* @__PURE__ */e.jsx(a.TableCell,{colSpan:7,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:r("Nothing logged yet.")})}),m.data.map((t,s)=>{const i=new Date(t.created_at);/* @__PURE__ */
return e.jsxs(a.TableRow,{className:"sunrice-row-in",style:{"--i":s},children:[
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-xs aia:text-muted-foreground",title:i.toLocaleString(n()),children:[
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:i.toLocaleDateString(n())}),
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:i.toLocaleTimeString(n())})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:t.user??void 0,children:t.user??"—"}),
/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-muted-foreground",children:t.ip})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("button",{type:"button",onClick:()=>C(t.id),title:t.prompt??void 0,"aria-haspopup":"dialog",className:"aia:block aia:max-w-full aia:cursor-pointer aia:truncate aia:rounded-sm aia:text-left aia:font-medium aia:underline-offset-4 aia:hover:underline",children:t.prompt||r("Request #:id",{id:t.id})}),t.error&&/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-destructive",title:t.error,children:t.error})]}),
/* @__PURE__ */e.jsx(a.TableCell,{children:/* @__PURE__ */e.jsx(p,{status:t.status})}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0 aia:text-xs",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:t.model??void 0,children:t.model??"—"}),(t.fallback??0)>0&&/* @__PURE__ */e.jsx("div",{className:"aia:text-amber-600",children:r("fallback #:n",{n:t.fallback??0})})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums",children:[o(t.tokens_in)," / ",o(t.tokens_out)]}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums aia:text-muted-foreground",children:x(t)})]},t.id)})]})]})}),m.last_page>1&&/* @__PURE__ */e.jsxs("div",{className:"aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm",children:[
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:m.current_page<=1,onClick:()=>y({page:m.current_page-1}),children:r("Previous")}),
/* @__PURE__ */e.jsx("span",{children:r("Page :page of :pages",{page:m.current_page,pages:m.last_page})}),
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:m.current_page>=m.last_page,onClick:()=>y({page:m.current_page+1}),children:r("Next")})]})]})}),
/* @__PURE__ */e.jsx(a.Dialog,{open:null!==N,onOpenChange:a=>!a&&k(null),children:/* @__PURE__ */e.jsx(a.DialogContent,{className:"aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto",children:N&&/* @__PURE__ */e.jsx(g,{detail:N})})})]})}const x=a=>a.latency_ms?`${(a.latency_ms/1e3).toLocaleString(n(),{maximumFractionDigits:1})} s`:"—";function p({status:t}){/* @__PURE__ */
return e.jsx(a.Badge,{variant:c[t]?.variant??"outline",className:"aia:shrink-0",children:r(c[t]?.label??t)})}function h({label:t,value:s,onChange:i,options:l}){/* @__PURE__ */
return e.jsxs(a.Select,{value:s??u,onValueChange:a=>i(a===u?void 0:a),children:[
/* @__PURE__ */e.jsx(a.SelectTrigger,{className:"aia:w-40","aria-label":t,children:/* @__PURE__ */e.jsx(a.SelectValue,{})}),
/* @__PURE__ */e.jsxs(a.SelectContent,{children:[
/* @__PURE__ */e.jsx(a.SelectItem,{value:u,children:r("Any :label",{label:t.toLowerCase()})}),l.map(t=>/* @__PURE__ */e.jsx(a.SelectItem,{value:t.value,children:t.label},t.value))]})]})}function g({detail:t}){const i=[[r("Admin"),t.user??"—"],[r("IP address"),t.ip??"—"],[r("Browser"),t.user_agent??"—"],[r("When"),new Date(t.created_at).toLocaleString(n())],[r("Status"),r(c[t.status]?.label??t.status)],[r("Provider"),t.provider??"—"],[r("Model"),`${t.model??"—"}${t.requested_model&&t.requested_model!==`${t.provider}:${t.model}`?` (${r("asked for :model",{model:t.requested_model})})`:""}`],[r("Fallback"),t.fallback?r("yes, #:n in the chain",{n:t.fallback}):r("no")],[r("Tokens in / out"),`${t.tokens_in} / ${t.tokens_out}`],[r("Duration"),x(t)],[r("Conversation"),t.conversation_id??"—"]];/* @__PURE__ */
return e.jsxs(e.Fragment,{children:[
/* @__PURE__ */e.jsxs(a.DialogHeader,{children:[
/* @__PURE__ */e.jsx(a.DialogTitle,{children:r("Request #:id",{id:t.id})}),
/* @__PURE__ */e.jsx(a.DialogDescription,{children:r("Secrets in prompts and replies are masked before they are stored.")})]}),
/* @__PURE__ */e.jsx("dl",{className:"aia:grid aia:grid-cols-[7rem_1fr] aia:sm:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm",children:i.map(([a,t])=>/* @__PURE__ */e.jsxs("div",{className:"aia:contents",children:[
/* @__PURE__ */e.jsx("dt",{className:"aia:text-muted-foreground",children:a}),
/* @__PURE__ */e.jsx("dd",{className:"aia:break-all",children:t})]},a))}),
/* @__PURE__ */e.jsx(j,{title:r("Prompt"),text:t.prompt}),
/* @__PURE__ */e.jsx(j,{title:r("Answer"),text:t.response}),t.error&&/* @__PURE__ */e.jsx(j,{title:r("Error"),text:t.error,destructive:!0}),t.tool_calls.length>0&&/* @__PURE__ */e.jsx(j,{title:r("Tool calls"),text:JSON.stringify(t.tool_calls,null,2)}),t.changes.length>0&&/* @__PURE__ */e.jsxs("div",{className:"aia:space-y-2",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:text-sm aia:font-medium",children:r("Changes")}),t.changes.map(a=>/* @__PURE__ */e.jsx(s,{change:a,compact:!0},a.id))]})]})}function j({title:a,text:t,destructive:s=!1}){/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:mb-1 aia:text-sm aia:font-medium",children:a}),
/* @__PURE__ */e.jsx("pre",{className:"aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words "+(s?"aia:text-destructive":""),children:t||"—"})]})}export{m as default};
