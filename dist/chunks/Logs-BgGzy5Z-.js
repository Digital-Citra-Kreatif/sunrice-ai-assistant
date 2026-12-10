import{u as a,j as e,c as s,r as t}from"./lib-BKnCTGLK.js";import{R as l,r as i,C as r}from"./ChangeCard-CbSQ6iW-.js";import{a as n,t as d}from"./admin-DNU_6REP.js";const o={ok:{label:"Answered",variant:"secondary"},error:{label:"Error",variant:"destructive"},refused:{label:"Refused",variant:"outline"},blocked:{label:"Blocked",variant:"outline"},pending:{label:"Pending",variant:"outline"}},c="__all";function u({filters:r,requests:u,users:h,models:p,keepDays:g}){a.useBreadcrumbs([{label:d("AI assistant"),href:n("ai-assistant")},{label:d("Log")}]);const[j,b]=l.useState(r.search??""),[v,f]=l.useState(null),w=a=>{const e=Object.fromEntries(Object.entries({...r,...a}).filter(([,a])=>void 0!==a&&""!==a&&a!==c));i.router.get(n("ai-assistant/logs"),e,{preserveState:!0,preserveScroll:!0,replace:!0})};/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx(a.PageHeader,{title:d("AI assistant log"),description:g?d("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.",{days:g}):d("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used."),menu:[{label:d("Usage"),href:n("ai-assistant/usage")},{label:d("Open the assistant"),href:n("ai-assistant")}]}),
/* @__PURE__ */e.jsx(a.Card,{children:/* @__PURE__ */e.jsxs(a.CardContent,{children:[
/* @__PURE__ */e.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3",children:[
/* @__PURE__ */e.jsx("form",{onSubmit:a=>{a.preventDefault(),w({search:j,page:1})},children:/* @__PURE__ */e.jsx(a.Input,{value:j,onChange:a=>b(a.target.value),placeholder:d("Search prompts, replies, IP"),className:"aia:w-64"})}),
/* @__PURE__ */e.jsx(m,{label:d("Status"),value:r.status,onChange:a=>w({status:a,page:1}),options:Object.entries(o).map(([a,e])=>({value:a,label:d(e.label)}))}),
/* @__PURE__ */e.jsx(m,{label:d("Admin"),value:r.user?String(r.user):void 0,onChange:a=>w({user:a?Number(a):void 0,page:1}),options:h.map(a=>({value:String(a.id),label:a.name}))}),
/* @__PURE__ */e.jsx(m,{label:d("Model"),value:r.model,onChange:a=>w({model:a,page:1}),options:p.map(a=>({value:a,label:a}))}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":d("From"),value:r.from??"",onChange:a=>w({from:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("input",{type:"date","aria-label":d("To"),value:r.to??"",onChange:a=>w({to:a.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */e.jsx("span",{className:"aia:ml-auto aia:text-sm aia:text-muted-foreground",children:d(":count requests",{count:u.total})})]}),
/* @__PURE__ */e.jsx("div",{className:"aia:w-full aia:overflow-x-auto",children:/* @__PURE__ */e.jsxs(a.Table,{className:"aia:w-full aia:min-w-[880px] aia:table-fixed",children:[
/* @__PURE__ */e.jsx(a.TableHeader,{children:/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[115px]",children:d("When")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[140px]",children:d("Admin")}),
/* @__PURE__ */e.jsx(a.TableHead,{children:d("Prompt")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[95px]",children:d("Status")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[165px]",children:d("Model")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[110px] aia:text-right",children:d("Tokens")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:w-[68px] aia:text-right",children:d("Time")})]})}),
/* @__PURE__ */e.jsxs(a.TableBody,{children:[0===u.data.length&&/* @__PURE__ */e.jsx(a.TableRow,{children:/* @__PURE__ */e.jsx(a.TableCell,{colSpan:7,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:d("Nothing logged yet.")})}),u.data.map((l,i)=>{const r=new Date(l.created_at);/* @__PURE__ */
return e.jsxs(a.TableRow,{className:"sunrice-row-in aia:cursor-pointer",style:{"--i":i},onClick:()=>(async a=>f(await t(n(`ai-assistant/logs/${a}`))))(l.id),children:[
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-xs aia:text-muted-foreground",title:r.toLocaleString(),children:[
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:r.toLocaleDateString()}),
/* @__PURE__ */e.jsx("div",{className:"aia:whitespace-nowrap",children:r.toLocaleTimeString()})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:l.user??void 0,children:l.user??"—"}),
/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-muted-foreground",children:l.ip})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:l.prompt??void 0,children:l.prompt}),l.error&&/* @__PURE__ */e.jsx("div",{className:"aia:truncate aia:text-xs aia:text-destructive",title:l.error,children:l.error})]}),
/* @__PURE__ */e.jsx(a.TableCell,{children:/* @__PURE__ */e.jsx(a.Badge,{variant:o[l.status]?.variant??"outline",children:d(o[l.status]?.label??l.status)})}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:min-w-0 aia:text-xs",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:truncate",title:l.model??void 0,children:l.model??"—"}),(l.fallback??0)>0&&/* @__PURE__ */e.jsx("div",{className:"aia:text-amber-600",children:d("fallback #:n",{n:l.fallback??0})})]}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums",children:[s(l.tokens_in)," / ",s(l.tokens_out)]}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:text-right aia:whitespace-nowrap aia:tabular-nums aia:text-muted-foreground",children:l.latency_ms?`${(l.latency_ms/1e3).toFixed(1)}s`:"—"})]},l.id)})]})]})}),u.last_page>1&&/* @__PURE__ */e.jsxs("div",{className:"aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm",children:[
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:u.current_page<=1,onClick:()=>w({page:u.current_page-1}),children:d("Previous")}),
/* @__PURE__ */e.jsx("span",{children:d("Page :page of :pages",{page:u.current_page,pages:u.last_page})}),
/* @__PURE__ */e.jsx(a.Button,{variant:"outline",size:"sm",disabled:u.current_page>=u.last_page,onClick:()=>w({page:u.current_page+1}),children:d("Next")})]})]})}),
/* @__PURE__ */e.jsx(a.Dialog,{open:null!==v,onOpenChange:a=>!a&&f(null),children:/* @__PURE__ */e.jsx(a.DialogContent,{className:"aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto",children:v&&/* @__PURE__ */e.jsx(x,{detail:v})})})]})}function m({label:s,value:t,onChange:l,options:i}){/* @__PURE__ */
return e.jsxs(a.Select,{value:t??c,onValueChange:a=>l(a===c?void 0:a),children:[
/* @__PURE__ */e.jsx(a.SelectTrigger,{className:"aia:w-40","aria-label":s,children:/* @__PURE__ */e.jsx(a.SelectValue,{})}),
/* @__PURE__ */e.jsxs(a.SelectContent,{children:[
/* @__PURE__ */e.jsx(a.SelectItem,{value:c,children:d("Any :label",{label:s.toLowerCase()})}),i.map(s=>/* @__PURE__ */e.jsx(a.SelectItem,{value:s.value,children:s.label},s.value))]})]})}function x({detail:s}){const t=[[d("Admin"),s.user??"—"],[d("IP address"),s.ip??"—"],[d("Browser"),s.user_agent??"—"],[d("When"),new Date(s.created_at).toLocaleString()],[d("Status"),d(o[s.status]?.label??s.status)],[d("Provider"),s.provider??"—"],[d("Model"),`${s.model??"—"}${s.requested_model&&s.requested_model!==`${s.provider}:${s.model}`?` (${d("asked for :model",{model:s.requested_model})})`:""}`],[d("Fallback"),s.fallback?d("yes, #:n in the chain",{n:s.fallback}):d("no")],[d("Tokens in / out"),`${s.tokens_in} / ${s.tokens_out}`],[d("Latency"),s.latency_ms?`${s.latency_ms} ms`:"—"],[d("Conversation"),s.conversation_id??"—"]];/* @__PURE__ */
return e.jsxs(e.Fragment,{children:[
/* @__PURE__ */e.jsxs(a.DialogHeader,{children:[
/* @__PURE__ */e.jsx(a.DialogTitle,{children:d("Request #:id",{id:s.id})}),
/* @__PURE__ */e.jsx(a.DialogDescription,{children:d("Secrets in prompts and replies are masked before they are stored.")})]}),
/* @__PURE__ */e.jsx("dl",{className:"aia:grid aia:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm",children:t.map(([a,s])=>/* @__PURE__ */e.jsxs("div",{className:"aia:contents",children:[
/* @__PURE__ */e.jsx("dt",{className:"aia:text-muted-foreground",children:a}),
/* @__PURE__ */e.jsx("dd",{className:"aia:break-all",children:s})]},a))}),
/* @__PURE__ */e.jsx(h,{title:d("Prompt"),text:s.prompt}),
/* @__PURE__ */e.jsx(h,{title:d("Reply"),text:s.response}),s.error&&/* @__PURE__ */e.jsx(h,{title:d("Error"),text:s.error,destructive:!0}),s.tool_calls.length>0&&/* @__PURE__ */e.jsx(h,{title:d("Tool calls"),text:JSON.stringify(s.tool_calls,null,2)}),s.changes.length>0&&/* @__PURE__ */e.jsxs("div",{className:"aia:space-y-2",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:text-sm aia:font-medium",children:d("Changes")}),s.changes.map(a=>/* @__PURE__ */e.jsx(r,{change:a,compact:!0},a.id))]})]})}function h({title:a,text:s,destructive:t=!1}){/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:mb-1 aia:text-sm aia:font-medium",children:a}),
/* @__PURE__ */e.jsx("pre",{className:"aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words "+(t?"aia:text-destructive":""),children:s||"—"})]})}export{u as default};
