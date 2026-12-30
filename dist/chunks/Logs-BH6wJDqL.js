import{u as a,j as e}from"./ui-CuxGDbl5.js";import{r as t}from"./react-BTxj7L55.js";import{R as s}from"./createLucideIcon-CxmBT8UH.js";import{a as i,t as l}from"./admin-CqI5-6gs.js";import{C as r}from"./ChangeCard-D9ia4H7t.js";import{l as n,c as o,r as d}from"./lib-CocejOsv.js";const c={ok:{label:"Answered",variant:"secondary"},error:{label:"Error",variant:"destructive"},stopped:{label:"Stopped",variant:"outline"},refused:{label:"Refused",variant:"outline"},blocked:{label:"Blocked",variant:"outline"},pending:{label:"Pending",variant:"outline"}},u="__all";function m({filters:r,requests:m,users:j,models:b,keepDays:v}){a.useBreadcrumbs([{label:l("AI assistant"),href:i("ai-assistant")},{label:l("Log")}]);const[f,w]=s.useState(r.search??""),[N,k]=s.useState(null),y=a=>{const e=Object.fromEntries(Object.entries({...r,...a}).filter(([,a])=>void 0!==a&&""!==a&&a!==u));t.router.get(i("ai-assistant/logs"),e,{preserveState:!0,preserveScroll:!0,replace:!0})},C=async a=>k(await d(i(`ai-assistant/logs/${a}`)));/* @__PURE__ */
return e.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */e.jsx(a.PageHeader,{title:l("AI assistant log"),description:v?l("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.",{days:v}):l("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used."),menu:[{label:l("Usage"),href:i("ai-assistant/usage")},{label:l("Open the assistant"),href:i("ai-assistant")}]}),
/* @__PURE__ */e.jsx(a.Card,{children:/* @__PURE__ */e.jsxs(a.CardContent,{children:[
/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3",children:[
/* @__PURE__ */e.jsx("form",{onSubmit:a=>{a.preventDefault(),y({search:f,page:1})},children:/* @__PURE__ */e.jsx(a.Input,{value:f,onChange:a=>w(a.target.value),placeholder:l("Search prompts, replies, IP"),className:"aia:w-64 aia:max-w-full"})}),
/* @__PURE__ */e.jsx(h,{label:l("Status"),value:r.status,onChange:a=>y({status:a,page:1}),options:Object.entries(c).map(([a,e])=>({value:a,label:l(e.label)}))}),
/* @__PURE__ */e.jsx(h,{label:l("Admin"),value:r.user?String(r.user):void 0,onChange:a=>y({user:a?Number(a):void 0,page:1}),options:j.map(a=>({value:String(a.id),label:a.name}))}),
/* @__PURE__ */e.jsx(h,{label:l("Model"),value:r.model,onChange:a=>y({model:a,page:1}),options:b.map(a=>({value:a,label:a}))}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":l("From"),value:r.from??"",onChange:a=>y({from:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":l("Until"),value:r.to??"",onChange:a=>y({to:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("span",{className:"aia:ml-auto aia:text-sm aia:text-muted-foreground",children:l(":count requests",{count:m.total})})]}),
/* @__PURE__ */e.jsxs("ul",{className:"aia:divide-y aia:divide-border aia:border-t aia:border-border aia:lg:hidden",children:[0===m.data.length&&/* @__PURE__ */e.jsx("li",{className:"aia:py-10 aia:text-center aia:text-sm aia:text-muted-foreground",children:l("Nothing logged yet.")}),m.data.map(a=>/* @__PURE__ */e.jsx("li",{children:/* @__PURE__ */e.jsxs("button",{type:"button",onClick:()=>C(a.id),className:"aia:flex aia:w-full aia:flex-col aia:gap-1.5 aia:py-3 aia:text-left aia:text-sm",children:[
/* @__PURE__ */e.jsxs("span",{className:"aia:flex aia:w-full aia:items-start aia:justify-between aia:gap-3",children:[
/* @__PURE__ */e.jsx("span",{className:"aia:line-clamp-2 aia:min-w-0 aia:font-medium aia:[overflow-wrap:anywhere]",children:a.prompt||"—"}),
/* @__PURE__ */e.jsx(p,{status:a.status})]}),a.error&&/* @__PURE__ */e.jsx("span",{className:"aia:line-clamp-2 aia:text-xs aia:text-destructive aia:[overflow-wrap:anywhere]",children:a.error}),
/* @__PURE__ */e.jsx("span",{className:"aia:text-xs aia:text-muted-foreground aia:[overflow-wrap:anywhere]",children:[a.user??"—",new Date(a.created_at).toLocaleString(n(),{dateStyle:"medium",timeStyle:"short"}),`${o(a.tokens_in)} / ${o(a.tokens_out)} ${l("tokens")}`].join(" · ")})]})},a.id))]}),
/* @__PURE__ */e.jsx("div",{className:"aia:hidden aia:w-full aia:overflow-x-auto aia:lg:block",children:/* @__PURE__ */e.jsxs(a.Table,{className:"aia:w-full aia:min-w-[880px] aia:table-fixed",children:[
/* @__PURE__ */e.jsx(a.TableHeader,{children:/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[115px]",children:l("When")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[140px]",children:l("Admin")}),
/* @__PURE__ */e.jsx(a.TableHead,{children:l("Prompt")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[95px]",children:l("Status")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[165px]",children:l("Model")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[110px] aia:text-right",children:l("Tokens")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[68px] aia:text-right",children:l("Duration")})]})}),
/* @__PURE__ */e.jsxs(a.TableBody,{children:[0===m.data.length&&/* @__PURE__ */e.jsx(a.TableRow,{children:/* @__PURE__ */e.jsx(a.TableCell,{colSpan:7,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:l("Nothing logged yet.")})}),m.data.map((t,s)=>{const i=new Date(t.created_at);/* @__PURE__ */
return e.jsxs(a.TableRow,{className:"sunrice-row-in",style:{"--i":s},children:[
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-xs aia:text-muted-foreground",title:i.toLocaleString(n()),children:[
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:i.toLocaleDateString(n())}),
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:i.toLocaleTimeString(n())})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:t.user??void 0,children:t.user??"—"}),
/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-muted-foreground",children:t.ip})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("button",{type:"button",onClick:()=>C(t.id),title:t.prompt??void 0,"aria-haspopup":"dialog",className:"aia:block aia:max-w-full aia:cursor-pointer aia:truncate aia:rounded-sm aia:text-left aia:font-medium aia:underline-offset-4 aia:hover:underline",children:t.prompt||l("Request #:id",{id:t.id})}),t.error&&/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-destructive",title:t.error,children:t.error})]}),
/* @__PURE__ */e.jsx(a.TableCell,{children:/* @__PURE__ */e.jsx(p,{status:t.status})}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0 aia:text-xs",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:t.model??void 0,children:t.model??"—"}),(t.fallback??0)>0&&/* @__PURE__ */e.jsx("div",{className:"aia:text-amber-600",children:l("fallback #:n",{n:t.fallback??0})})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums",children:[o(t.tokens_in)," / ",o(t.tokens_out)]}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums aia:text-muted-foreground",children:x(t)})]},t.id)})]})]})}),m.last_page>1&&/* @__PURE__ */e.jsxs("div",{className:"aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm",children:[
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:m.current_page<=1,onClick:()=>y({page:m.current_page-1}),children:l("Previous")}),
/* @__PURE__ */e.jsx("span",{children:l("Page :page of :pages",{page:m.current_page,pages:m.last_page})}),
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:m.current_page>=m.last_page,onClick:()=>y({page:m.current_page+1}),children:l("Next")})]})]})}),
/* @__PURE__ */e.jsx(a.Dialog,{open:null!==N,onOpenChange:a=>!a&&k(null),children:/* @__PURE__ */e.jsx(a.DialogContent,{className:"aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto",children:N&&/* @__PURE__ */e.jsx(g,{detail:N})})})]})}const x=a=>a.latency_ms?`${(a.latency_ms/1e3).toLocaleString(n(),{maximumFractionDigits:1})} s`:"—";function p({status:t}){/* @__PURE__ */
return e.jsx(a.Badge,{variant:c[t]?.variant??"outline",className:"aia:shrink-0",children:l(c[t]?.label??t)})}function h({label:t,value:s,onChange:i,options:r}){/* @__PURE__ */
return e.jsxs(a.Select,{value:s??u,onValueChange:a=>i(a===u?void 0:a),children:[
/* @__PURE__ */e.jsx(a.SelectTrigger,{className:"aia:w-40","aria-label":t,children:/* @__PURE__ */e.jsx(a.SelectValue,{})}),
/* @__PURE__ */e.jsxs(a.SelectContent,{children:[
/* @__PURE__ */e.jsx(a.SelectItem,{value:u,children:l("Any :label",{label:t.toLowerCase()})}),r.map(t=>/* @__PURE__ */e.jsx(a.SelectItem,{value:t.value,children:t.label},t.value))]})]})}function g({detail:t}){const s=[[l("Admin"),t.user??"—"],[l("IP address"),t.ip??"—"],[l("Browser"),t.user_agent??"—"],[l("When"),new Date(t.created_at).toLocaleString(n())],[l("Status"),l(c[t.status]?.label??t.status)],[l("Provider"),t.provider??"—"],[l("Model"),`${t.model??"—"}${t.requested_model&&t.requested_model!==`${t.provider}:${t.model}`?` (${l("asked for :model",{model:t.requested_model})})`:""}`],[l("Fallback"),t.fallback?l("yes, #:n in the chain",{n:t.fallback}):l("no")],[l("Tokens in / out"),`${t.tokens_in} / ${t.tokens_out}`],[l("Duration"),x(t)],[l("Conversation"),t.conversation_id??"—"]];/* @__PURE__ */
return e.jsxs(e.Fragment,{children:[
/* @__PURE__ */e.jsxs(a.DialogHeader,{children:[
/* @__PURE__ */e.jsx(a.DialogTitle,{children:l("Request #:id",{id:t.id})}),
/* @__PURE__ */e.jsx(a.DialogDescription,{children:l("Secrets in prompts and replies are masked before they are stored.")})]}),
/* @__PURE__ */e.jsx("dl",{className:"aia:grid aia:grid-cols-[7rem_1fr] aia:sm:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm",children:s.map(([a,t])=>/* @__PURE__ */e.jsxs("div",{className:"aia:contents",children:[
/* @__PURE__ */e.jsx("dt",{className:"aia:text-muted-foreground",children:a}),
/* @__PURE__ */e.jsx("dd",{className:"aia:break-all",children:t})]},a))}),
/* @__PURE__ */e.jsx(j,{title:l("Prompt"),text:t.prompt}),
/* @__PURE__ */e.jsx(j,{title:l("Answer"),text:t.response}),t.error&&/* @__PURE__ */e.jsx(j,{title:l("Error"),text:t.error,destructive:!0}),t.tool_calls.length>0&&/* @__PURE__ */e.jsx(j,{title:l("Tool calls"),text:JSON.stringify(t.tool_calls,null,2)}),t.changes.length>0&&/* @__PURE__ */e.jsxs("div",{className:"aia:space-y-2",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:text-sm aia:font-medium",children:l("Changes")}),t.changes.map(a=>/* @__PURE__ */e.jsx(r,{change:a,compact:!0},a.id))]})]})}function j({title:a,text:t,destructive:s=!1}){/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:mb-1 aia:text-sm aia:font-medium",children:a}),
/* @__PURE__ */e.jsx("pre",{className:"aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words "+(s?"aia:text-destructive":""),children:t||"—"})]})}export{m as default};
