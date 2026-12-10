import{u as e,j as a,c as s,m as t,r as l}from"./lib-CaWBGy8a.js";import{R as i,r,C as n}from"./ChangeCard-mvr2OacT.js";import{a as d,t as o}from"./admin-BQcXeaJR.js";const c={ok:{label:"Answered",variant:"secondary"},error:{label:"Error",variant:"destructive"},refused:{label:"Refused",variant:"outline"},blocked:{label:"Blocked",variant:"outline"},pending:{label:"Pending",variant:"outline"}},u="__all";function m({filters:n,requests:m,users:p,models:g,keepDays:b}){e.useBreadcrumbs([{label:o("AI assistant"),href:d("ai-assistant")},{label:o("Log")}]);const[j,v]=i.useState(n.search??""),[f,N]=i.useState(null),C=e=>{const a=Object.fromEntries(Object.entries({...n,...e}).filter(([,e])=>void 0!==e&&""!==e&&e!==u));r.router.get(d("ai-assistant/logs"),a,{preserveState:!0,preserveScroll:!0,replace:!0})};/* @__PURE__ */
return a.jsxs("div",{children:[
/* @__PURE__ */a.jsx(e.PageHeader,{title:o("AI assistant log"),description:b?o("Every request to the assistant: who asked, what it answered, the tools it used and what it cost. Kept for :days days.",{days:b}):o("Every request to the assistant: who asked, what it answered, the tools it used and what it cost."),menu:[{label:o("Usage and spend"),href:d("ai-assistant/usage")},{label:o("Open the assistant"),href:d("ai-assistant")}]}),
/* @__PURE__ */a.jsx(e.Card,{children:/* @__PURE__ */a.jsxs(e.CardContent,{children:[
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3",children:[
/* @__PURE__ */a.jsx("form",{onSubmit:e=>{e.preventDefault(),C({search:j,page:1})},children:/* @__PURE__ */a.jsx(e.Input,{value:j,onChange:e=>v(e.target.value),placeholder:o("Search prompts, replies, IP"),className:"aia:w-64"})}),
/* @__PURE__ */a.jsx(x,{label:o("Status"),value:n.status,onChange:e=>C({status:e,page:1}),options:Object.entries(c).map(([e,a])=>({value:e,label:o(a.label)}))}),
/* @__PURE__ */a.jsx(x,{label:o("Admin"),value:n.user?String(n.user):void 0,onChange:e=>C({user:e?Number(e):void 0,page:1}),options:p.map(e=>({value:String(e.id),label:e.name}))}),
/* @__PURE__ */a.jsx(x,{label:o("Model"),value:n.model,onChange:e=>C({model:e,page:1}),options:g.map(e=>({value:e,label:e}))}),
/* @__PURE__ */a.jsx("input",{type:"date","aria-label":o("From"),value:n.from??"",onChange:e=>C({from:e.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */a.jsx("input",{type:"date","aria-label":o("To"),value:n.to??"",onChange:e=>C({to:e.target.value,page:1}),className:"aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm"}),
/* @__PURE__ */a.jsx("span",{className:"aia:ml-auto aia:text-sm aia:text-muted-foreground",children:o(":count requests",{count:m.total})})]}),
/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:o("When")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:o("Admin")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:o("Prompt")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:o("Status")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:o("Model")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:"aia:text-right",children:o("Tokens")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:"aia:text-right",children:o("Cost")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:"aia:text-right",children:o("Time")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===m.data.length&&/* @__PURE__ */a.jsx(e.TableRow,{children:/* @__PURE__ */a.jsx(e.TableCell,{colSpan:8,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:o("Nothing logged yet.")})}),m.data.map((i,r)=>/* @__PURE__ */a.jsxs(e.TableRow,{className:"sunrice-row-in aia:cursor-pointer",style:{"--i":r},onClick:()=>(async e=>N(await l(d(`ai-assistant/logs/${e}`))))(i.id),children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:whitespace-nowrap aia:text-muted-foreground",children:new Date(i.created_at).toLocaleString()}),
/* @__PURE__ */a.jsxs(e.TableCell,{children:[
/* @__PURE__ */a.jsx("div",{children:i.user??"—"}),
/* @__PURE__ */a.jsx("div",{className:"aia:text-xs aia:text-muted-foreground",children:i.ip})]}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:"aia:max-w-md",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:truncate",children:i.prompt}),i.error&&/* @__PURE__ */a.jsx("div",{className:"aia:truncate aia:text-xs aia:text-destructive",children:i.error})]}),
/* @__PURE__ */a.jsx(e.TableCell,{children:/* @__PURE__ */a.jsx(e.Badge,{variant:c[i.status]?.variant??"outline",children:o(c[i.status]?.label??i.status)})}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:"aia:text-xs",children:[
/* @__PURE__ */a.jsx("div",{children:i.model??"—"}),(i.fallback??0)>0&&/* @__PURE__ */a.jsx("div",{className:"aia:text-amber-600",children:o("fallback #:n",{n:i.fallback??0})})]}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:"aia:text-right aia:tabular-nums",children:[s(i.tokens_in)," / ",s(i.tokens_out)]}),
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:text-right aia:tabular-nums",children:t(i.cost)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:text-right aia:tabular-nums aia:text-muted-foreground",children:i.latency_ms?`${(i.latency_ms/1e3).toFixed(1)}s`:"—"})]},i.id))]})]}),m.last_page>1&&/* @__PURE__ */a.jsxs("div",{className:"aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm",children:[
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:m.current_page<=1,onClick:()=>C({page:m.current_page-1}),children:o("Previous")}),
/* @__PURE__ */a.jsx("span",{children:o("Page :page of :pages",{page:m.current_page,pages:m.last_page})}),
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:m.current_page>=m.last_page,onClick:()=>C({page:m.current_page+1}),children:o("Next")})]})]})}),
/* @__PURE__ */a.jsx(e.Dialog,{open:null!==f,onOpenChange:e=>!e&&N(null),children:/* @__PURE__ */a.jsx(e.DialogContent,{className:"aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto",children:f&&/* @__PURE__ */a.jsx(h,{detail:f})})})]})}function x({label:s,value:t,onChange:l,options:i}){/* @__PURE__ */
return a.jsxs(e.Select,{value:t??u,onValueChange:e=>l(e===u?void 0:e),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{className:"aia:w-40","aria-label":s,children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsxs(e.SelectContent,{children:[
/* @__PURE__ */a.jsx(e.SelectItem,{value:u,children:o("Any :label",{label:s.toLowerCase()})}),i.map(s=>/* @__PURE__ */a.jsx(e.SelectItem,{value:s.value,children:s.label},s.value))]})]})}function h({detail:s}){const l=[[o("Admin"),s.user??"—"],[o("IP address"),s.ip??"—"],[o("Browser"),s.user_agent??"—"],[o("When"),new Date(s.created_at).toLocaleString()],[o("Status"),o(c[s.status]?.label??s.status)],[o("Provider"),s.provider??"—"],[o("Model"),`${s.model??"—"}${s.requested_model&&s.requested_model!==`${s.provider}:${s.model}`?` (${o("asked for :model",{model:s.requested_model})})`:""}`],[o("Fallback"),s.fallback?o("yes, #:n in the chain",{n:s.fallback}):o("no")],[o("Tokens in / out"),`${s.tokens_in} / ${s.tokens_out}`],[o("Estimated cost"),t(s.cost)],[o("Latency"),s.latency_ms?`${s.latency_ms} ms`:"—"],[o("Conversation"),s.conversation_id??"—"]];/* @__PURE__ */
return a.jsxs(a.Fragment,{children:[
/* @__PURE__ */a.jsxs(e.DialogHeader,{children:[
/* @__PURE__ */a.jsx(e.DialogTitle,{children:o("Request #:id",{id:s.id})}),
/* @__PURE__ */a.jsx(e.DialogDescription,{children:o("Secrets in prompts and replies are masked before they are stored.")})]}),
/* @__PURE__ */a.jsx("dl",{className:"aia:grid aia:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm",children:l.map(([e,s])=>/* @__PURE__ */a.jsxs("div",{className:"aia:contents",children:[
/* @__PURE__ */a.jsx("dt",{className:"aia:text-muted-foreground",children:e}),
/* @__PURE__ */a.jsx("dd",{className:"aia:break-all",children:s})]},e))}),
/* @__PURE__ */a.jsx(p,{title:o("Prompt"),text:s.prompt}),
/* @__PURE__ */a.jsx(p,{title:o("Reply"),text:s.response}),s.error&&/* @__PURE__ */a.jsx(p,{title:o("Error"),text:s.error,destructive:!0}),s.tool_calls.length>0&&/* @__PURE__ */a.jsx(p,{title:o("Tool calls"),text:JSON.stringify(s.tool_calls,null,2)}),s.changes.length>0&&/* @__PURE__ */a.jsxs("div",{className:"aia:space-y-2",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:text-sm aia:font-medium",children:o("Changes")}),s.changes.map(e=>/* @__PURE__ */a.jsx(n,{change:e,compact:!0},e.id))]})]})}function p({title:e,text:s,destructive:t=!1}){/* @__PURE__ */
return a.jsxs("div",{children:[
/* @__PURE__ */a.jsx("div",{className:"aia:mb-1 aia:text-sm aia:font-medium",children:e}),
/* @__PURE__ */a.jsx("pre",{className:"aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words "+(t?"aia:text-destructive":""),children:s||"—"})]})}export{m as default};
