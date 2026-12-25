import{u as a,j as e}from"./ui-CuxGDbl5.js";import{r as s,C as t}from"./ChangeCard-CfJTzbZd.js";import{R as i}from"./createLucideIcon-CxmBT8UH.js";import{a as l,t as r}from"./admin-BOVxpt8a.js";import{c as n,r as o}from"./lib-D4IaKFO3.js";const d={ok:{label:"Answered",variant:"secondary"},error:{label:"Error",variant:"destructive"},stopped:{label:"Stopped",variant:"outline"},refused:{label:"Refused",variant:"outline"},blocked:{label:"Blocked",variant:"outline"},pending:{label:"Pending",variant:"outline"}},c="__all";function u({filters:t,requests:u,users:h,models:p,keepDays:g}){a.useBreadcrumbs([{label:r("AI assistant"),href:l("ai-assistant")},{label:r("Log")}]);const[j,b]=i.useState(t.search??""),[v,f]=i.useState(null),w=a=>{const e=Object.fromEntries(Object.entries({...t,...a}).filter(([,a])=>void 0!==a&&""!==a&&a!==c));s.router.get(l("ai-assistant/logs"),e,{preserveState:!0,preserveScroll:!0,replace:!0})};/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx(a.PageHeader,{title:r("AI assistant log"),description:g?r("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.",{days:g}):r("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used."),menu:[{label:r("Usage"),href:l("ai-assistant/usage")},{label:r("Open the assistant"),href:l("ai-assistant")}]}),
/* @__PURE__ */e.jsx(a.Card,{children:/* @__PURE__ */e.jsxs(a.CardContent,{children:[
/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3",children:[
/* @__PURE__ */e.jsx("form",{onSubmit:a=>{a.preventDefault(),w({search:j,page:1})},children:/* @__PURE__ */e.jsx(a.Input,{value:j,onChange:a=>b(a.target.value),placeholder:r("Search prompts, replies, IP"),className:"aia:w-64"})}),
/* @__PURE__ */e.jsx(m,{label:r("Status"),value:t.status,onChange:a=>w({status:a,page:1}),options:Object.entries(d).map(([a,e])=>({value:a,label:r(e.label)}))}),
/* @__PURE__ */e.jsx(m,{label:r("Admin"),value:t.user?String(t.user):void 0,onChange:a=>w({user:a?Number(a):void 0,page:1}),options:h.map(a=>({value:String(a.id),label:a.name}))}),
/* @__PURE__ */e.jsx(m,{label:r("Model"),value:t.model,onChange:a=>w({model:a,page:1}),options:p.map(a=>({value:a,label:a}))}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":r("From"),value:t.from??"",onChange:a=>w({from:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":r("To"),value:t.to??"",onChange:a=>w({to:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("span",{className:"aia:ml-auto aia:text-sm aia:text-muted-foreground",children:r(":count requests",{count:u.total})})]}),
/* @__PURE__ */e.jsx("div",{className:"aia:w-full aia:overflow-x-auto",children:/* @__PURE__ */e.jsxs(a.Table,{className:"aia:w-full aia:min-w-[880px] aia:table-fixed",children:[
/* @__PURE__ */e.jsx(a.TableHeader,{children:/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[115px]",children:r("When")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[140px]",children:r("Admin")}),
/* @__PURE__ */e.jsx(a.TableHead,{children:r("Prompt")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[95px]",children:r("Status")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[165px]",children:r("Model")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[110px] aia:text-right",children:r("Tokens")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[68px] aia:text-right",children:r("Time")})]})}),
/* @__PURE__ */e.jsxs(a.TableBody,{children:[0===u.data.length&&/* @__PURE__ */e.jsx(a.TableRow,{children:/* @__PURE__ */e.jsx(a.TableCell,{colSpan:7,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:r("Nothing logged yet.")})}),u.data.map((s,t)=>{const i=new Date(s.created_at);/* @__PURE__ */
return e.jsxs(a.TableRow,{className:"sunrice-row-in aia:cursor-pointer",style:{"--i":t},onClick:()=>(async a=>f(await o(l(`ai-assistant/logs/${a}`))))(s.id),children:[
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-xs aia:text-muted-foreground",title:i.toLocaleString(),children:[
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:i.toLocaleDateString()}),
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:i.toLocaleTimeString()})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:s.user??void 0,children:s.user??"—"}),
/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-muted-foreground",children:s.ip})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:s.prompt??void 0,children:s.prompt}),s.error&&/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-destructive",title:s.error,children:s.error})]}),
/* @__PURE__ */e.jsx(a.TableCell,{children:/* @__PURE__ */e.jsx(a.Badge,{variant:d[s.status]?.variant??"outline",children:r(d[s.status]?.label??s.status)})}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0 aia:text-xs",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:s.model??void 0,children:s.model??"—"}),(s.fallback??0)>0&&/* @__PURE__ */e.jsx("div",{className:"aia:text-amber-600",children:r("fallback #:n",{n:s.fallback??0})})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums",children:[n(s.tokens_in)," / ",n(s.tokens_out)]}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums aia:text-muted-foreground",children:s.latency_ms?`${(s.latency_ms/1e3).toFixed(1)}s`:"—"})]},s.id)})]})]})}),u.last_page>1&&/* @__PURE__ */e.jsxs("div",{className:"aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm",children:[
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:u.current_page<=1,onClick:()=>w({page:u.current_page-1}),children:r("Previous")}),
/* @__PURE__ */e.jsx("span",{children:r("Page :page of :pages",{page:u.current_page,pages:u.last_page})}),
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:u.current_page>=u.last_page,onClick:()=>w({page:u.current_page+1}),children:r("Next")})]})]})}),
/* @__PURE__ */e.jsx(a.Dialog,{open:null!==v,onOpenChange:a=>!a&&f(null),children:/* @__PURE__ */e.jsx(a.DialogContent,{className:"aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto",children:v&&/* @__PURE__ */e.jsx(x,{detail:v})})})]})}function m({label:s,value:t,onChange:i,options:l}){/* @__PURE__ */
return e.jsxs(a.Select,{value:t??c,onValueChange:a=>i(a===c?void 0:a),children:[
/* @__PURE__ */e.jsx(a.SelectTrigger,{className:"aia:w-40","aria-label":s,children:/* @__PURE__ */e.jsx(a.SelectValue,{})}),
/* @__PURE__ */e.jsxs(a.SelectContent,{children:[
/* @__PURE__ */e.jsx(a.SelectItem,{value:c,children:r("Any :label",{label:s.toLowerCase()})}),l.map(s=>/* @__PURE__ */e.jsx(a.SelectItem,{value:s.value,children:s.label},s.value))]})]})}function x({detail:s}){const i=[[r("Admin"),s.user??"—"],[r("IP address"),s.ip??"—"],[r("Browser"),s.user_agent??"—"],[r("When"),new Date(s.created_at).toLocaleString()],[r("Status"),r(d[s.status]?.label??s.status)],[r("Provider"),s.provider??"—"],[r("Model"),`${s.model??"—"}${s.requested_model&&s.requested_model!==`${s.provider}:${s.model}`?` (${r("asked for :model",{model:s.requested_model})})`:""}`],[r("Fallback"),s.fallback?r("yes, #:n in the chain",{n:s.fallback}):r("no")],[r("Tokens in / out"),`${s.tokens_in} / ${s.tokens_out}`],[r("Latency"),s.latency_ms?`${s.latency_ms} ms`:"—"],[r("Conversation"),s.conversation_id??"—"]];/* @__PURE__ */
return e.jsxs(e.Fragment,{children:[
/* @__PURE__ */e.jsxs(a.DialogHeader,{children:[
/* @__PURE__ */e.jsx(a.DialogTitle,{children:r("Request #:id",{id:s.id})}),
/* @__PURE__ */e.jsx(a.DialogDescription,{children:r("Secrets in prompts and replies are masked before they are stored.")})]}),
/* @__PURE__ */e.jsx("dl",{className:"aia:grid aia:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm",children:i.map(([a,s])=>/* @__PURE__ */e.jsxs("div",{className:"aia:contents",children:[
/* @__PURE__ */e.jsx("dt",{className:"aia:text-muted-foreground",children:a}),
/* @__PURE__ */e.jsx("dd",{className:"aia:break-all",children:s})]},a))}),
/* @__PURE__ */e.jsx(h,{title:r("Prompt"),text:s.prompt}),
/* @__PURE__ */e.jsx(h,{title:r("Reply"),text:s.response}),s.error&&/* @__PURE__ */e.jsx(h,{title:r("Error"),text:s.error,destructive:!0}),s.tool_calls.length>0&&/* @__PURE__ */e.jsx(h,{title:r("Tool calls"),text:JSON.stringify(s.tool_calls,null,2)}),s.changes.length>0&&/* @__PURE__ */e.jsxs("div",{className:"aia:space-y-2",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:text-sm aia:font-medium",children:r("Changes")}),s.changes.map(a=>/* @__PURE__ */e.jsx(t,{change:a,compact:!0},a.id))]})]})}function h({title:a,text:s,destructive:t=!1}){/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:mb-1 aia:text-sm aia:font-medium",children:a}),
/* @__PURE__ */e.jsx("pre",{className:"aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words "+(t?"aia:text-destructive":""),children:s||"—"})]})}export{u as default};
