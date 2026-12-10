import{u as e,j as a,c as s,r as t}from"./lib-hAZ54yHt.js";import{R as l,r as i,C as r}from"./ChangeCard-DFSXtlY8.js";import{a as n,t as d}from"./admin-BQwd4xs2.js";const o={ok:{label:"Answered",variant:"secondary"},error:{label:"Error",variant:"destructive"},refused:{label:"Refused",variant:"outline"},blocked:{label:"Blocked",variant:"outline"},pending:{label:"Pending",variant:"outline"}},c="__all";function u({filters:r,requests:u,users:h,models:p,keepDays:g}){e.useBreadcrumbs([{label:d("AI assistant"),href:n("ai-assistant")},{label:d("Log")}]);const[j,b]=l.useState(r.search??""),[v,f]=l.useState(null),N=e=>{const a=Object.fromEntries(Object.entries({...r,...e}).filter(([,e])=>void 0!==e&&""!==e&&e!==c));i.router.get(n("ai-assistant/logs"),a,{preserveState:!0,preserveScroll:!0,replace:!0})};/* @__PURE__ */
return a.jsxs("div",{children:[
/* @__PURE__ */a.jsx(e.PageHeader,{title:d("AI assistant log"),description:g?d("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.",{days:g}):d("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used."),menu:[{label:d("Usage"),href:n("ai-assistant/usage")},{label:d("Open the assistant"),href:n("ai-assistant")}]}),
/* @__PURE__ */a.jsx(e.Card,{children:/* @__PURE__ */a.jsxs(e.CardContent,{children:[
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3",children:[
/* @__PURE__ */a.jsx("form",{onSubmit:e=>{e.preventDefault(),N({search:j,page:1})},children:/* @__PURE__ */a.jsx(e.Input,{value:j,onChange:e=>b(e.target.value),placeholder:d("Search prompts, replies, IP"),className:"aia:w-64"})}),
/* @__PURE__ */a.jsx(m,{label:d("Status"),value:r.status,onChange:e=>N({status:e,page:1}),options:Object.entries(o).map(([e,a])=>({value:e,label:d(a.label)}))}),
/* @__PURE__ */a.jsx(m,{label:d("Admin"),value:r.user?String(r.user):void 0,onChange:e=>N({user:e?Number(e):void 0,page:1}),options:h.map(e=>({value:String(e.id),label:e.name}))}),
/* @__PURE__ */a.jsx(m,{label:d("Model"),value:r.model,onChange:e=>N({model:e,page:1}),options:p.map(e=>({value:e,label:e}))}),
/* @__PURE__ */a.jsx("input",{type:"date","aria-label":d("From"),value:r.from??"",onChange:e=>N({from:e.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */a.jsx("input",{type:"date","aria-label":d("To"),value:r.to??"",onChange:e=>N({to:e.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */a.jsx("span",{className:"aia:ml-auto aia:text-sm aia:text-muted-foreground",children:d(":count requests",{count:u.total})})]}),
/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:d("When")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:d("Admin")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:d("Prompt")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:d("Status")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:d("Model")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:"aia:text-right",children:d("Tokens")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:"aia:text-right",children:d("Time")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===u.data.length&&/* @__PURE__ */a.jsx(e.TableRow,{children:/* @__PURE__ */a.jsx(e.TableCell,{colSpan:7,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:d("Nothing logged yet.")})}),u.data.map((l,i)=>/* @__PURE__ */a.jsxs(e.TableRow,{className:"sunrice-row-in aia:cursor-pointer",style:{"--i":i},onClick:()=>(async e=>f(await t(n(`ai-assistant/logs/${e}`))))(l.id),children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:whitespace-nowrap aia:text-muted-foreground",children:new Date(l.created_at).toLocaleString()}),
/* @__PURE__ */a.jsxs(e.TableCell,{children:[
/* @__PURE__ */a.jsx("div",{children:l.user??"—"}),
/* @__PURE__ */a.jsx("div",{className:"aia:text-xs aia:text-muted-foreground",children:l.ip})]}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:"aia:max-w-md",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:truncate",children:l.prompt}),l.error&&/* @__PURE__ */a.jsx("div",{className:"aia:truncate aia:text-xs aia:text-destructive",children:l.error})]}),
/* @__PURE__ */a.jsx(e.TableCell,{children:/* @__PURE__ */a.jsx(e.Badge,{variant:o[l.status]?.variant??"outline",children:d(o[l.status]?.label??l.status)})}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:"aia:text-xs",children:[
/* @__PURE__ */a.jsx("div",{children:l.model??"—"}),(l.fallback??0)>0&&/* @__PURE__ */a.jsx("div",{className:"aia:text-amber-600",children:d("fallback #:n",{n:l.fallback??0})})]}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:"aia:text-right aia:tabular-nums",children:[s(l.tokens_in)," / ",s(l.tokens_out)]}),
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:text-right aia:tabular-nums aia:text-muted-foreground",children:l.latency_ms?`${(l.latency_ms/1e3).toFixed(1)}s`:"—"})]},l.id))]})]}),u.last_page>1&&/* @__PURE__ */a.jsxs("div",{className:"aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm",children:[
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:u.current_page<=1,onClick:()=>N({page:u.current_page-1}),children:d("Previous")}),
/* @__PURE__ */a.jsx("span",{children:d("Page :page of :pages",{page:u.current_page,pages:u.last_page})}),
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:u.current_page>=u.last_page,onClick:()=>N({page:u.current_page+1}),children:d("Next")})]})]})}),
/* @__PURE__ */a.jsx(e.Dialog,{open:null!==v,onOpenChange:e=>!e&&f(null),children:/* @__PURE__ */a.jsx(e.DialogContent,{className:"aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto",children:v&&/* @__PURE__ */a.jsx(x,{detail:v})})})]})}function m({label:s,value:t,onChange:l,options:i}){/* @__PURE__ */
return a.jsxs(e.Select,{value:t??c,onValueChange:e=>l(e===c?void 0:e),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{className:"aia:w-40","aria-label":s,children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsxs(e.SelectContent,{children:[
/* @__PURE__ */a.jsx(e.SelectItem,{value:c,children:d("Any :label",{label:s.toLowerCase()})}),i.map(s=>/* @__PURE__ */a.jsx(e.SelectItem,{value:s.value,children:s.label},s.value))]})]})}function x({detail:s}){const t=[[d("Admin"),s.user??"—"],[d("IP address"),s.ip??"—"],[d("Browser"),s.user_agent??"—"],[d("When"),new Date(s.created_at).toLocaleString()],[d("Status"),d(o[s.status]?.label??s.status)],[d("Provider"),s.provider??"—"],[d("Model"),`${s.model??"—"}${s.requested_model&&s.requested_model!==`${s.provider}:${s.model}`?` (${d("asked for :model",{model:s.requested_model})})`:""}`],[d("Fallback"),s.fallback?d("yes, #:n in the chain",{n:s.fallback}):d("no")],[d("Tokens in / out"),`${s.tokens_in} / ${s.tokens_out}`],[d("Latency"),s.latency_ms?`${s.latency_ms} ms`:"—"],[d("Conversation"),s.conversation_id??"—"]];/* @__PURE__ */
return a.jsxs(a.Fragment,{children:[
/* @__PURE__ */a.jsxs(e.DialogHeader,{children:[
/* @__PURE__ */a.jsx(e.DialogTitle,{children:d("Request #:id",{id:s.id})}),
/* @__PURE__ */a.jsx(e.DialogDescription,{children:d("Secrets in prompts and replies are masked before they are stored.")})]}),
/* @__PURE__ */a.jsx("dl",{className:"aia:grid aia:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm",children:t.map(([e,s])=>/* @__PURE__ */a.jsxs("div",{className:"aia:contents",children:[
/* @__PURE__ */a.jsx("dt",{className:"aia:text-muted-foreground",children:e}),
/* @__PURE__ */a.jsx("dd",{className:"aia:break-all",children:s})]},e))}),
/* @__PURE__ */a.jsx(h,{title:d("Prompt"),text:s.prompt}),
/* @__PURE__ */a.jsx(h,{title:d("Reply"),text:s.response}),s.error&&/* @__PURE__ */a.jsx(h,{title:d("Error"),text:s.error,destructive:!0}),s.tool_calls.length>0&&/* @__PURE__ */a.jsx(h,{title:d("Tool calls"),text:JSON.stringify(s.tool_calls,null,2)}),s.changes.length>0&&/* @__PURE__ */a.jsxs("div",{className:"aia:space-y-2",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:text-sm aia:font-medium",children:d("Changes")}),s.changes.map(e=>/* @__PURE__ */a.jsx(r,{change:e,compact:!0},e.id))]})]})}function h({title:e,text:s,destructive:t=!1}){/* @__PURE__ */
return a.jsxs("div",{children:[
/* @__PURE__ */a.jsx("div",{className:"aia:mb-1 aia:text-sm aia:font-medium",children:e}),
/* @__PURE__ */a.jsx("pre",{className:"aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words "+(t?"aia:text-destructive":""),children:s||"—"})]})}export{u as default};
