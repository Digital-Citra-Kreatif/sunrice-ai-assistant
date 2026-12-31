import{u as e,j as a}from"./ui-CuxGDbl5.js";import{r as l}from"./react-BTxj7L55.js";import{a as s,t as r}from"./admin-B1KXYavV.js";import{c as t}from"./lib-CewQxJSn.js";import{a as i,S as o,d as n}from"./log-BKoLq61h.js";import{c as d}from"./createLucideIcon-CxmBT8UH.js";import{X as c}from"./x-DW29TJ8C.js";const h={name:"list-filter",size:24,node:[["path",{d:"M2 5h20",key:"1fs1ex"}],["path",{d:"M6 12h12",key:"8npq4p"}],["path",{d:"M9 19h6",key:"456am0"}]]},m=d(h),u="__all";function x({filters:d,requests:h,perPageOptions:u,preferences:x,users:g,models:j,keepDays:f}){e.useBreadcrumbs([{label:r("AI assistant"),href:s("ai-assistant")},{label:r("Log")}]);const{setPerPage:b}=e.useTablePreferences(x.key,x),v=s("ai-assistant/logs"),w=e=>{const a=Object.fromEntries(Object.entries(e).filter(([,e])=>null!=e&&""!==e));l.router.get(v,{...a,per_page:e.per_page??h.perPage},{preserveState:!0,preserveScroll:!0,replace:!0})},N=e=>w({...d,...e}),T=[d.user,d.model,d.from||d.to].filter(Boolean).length,C=T>0||Boolean(d.status||d.search),y=()=>w({});/* @__PURE__ */
return a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */a.jsx(l.Head,{title:r("AI assistant log")}),
/* @__PURE__ */a.jsx(e.PageHeader,{title:r("AI assistant log"),description:f?r("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.",{days:f}):r("Every request to the assistant: who asked, what it answered, the tools it used and the tokens used."),menu:[{label:r("Usage"),href:s("ai-assistant/usage")},{label:r("Open the assistant"),href:s("ai-assistant")}]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-wrap aia:items-center aia:gap-2",children:[
/* @__PURE__ */a.jsx(e.SearchInput,{value:d.search,onSearch:e=>N({search:e}),placeholder:r("Search prompts, replies, IP"),"aria-label":r("Search prompts, replies, IP")}),
/* @__PURE__ */a.jsx(p,{label:r("Status"),value:d.status,onChange:e=>N({status:e}),options:Object.entries(i).map(([e,a])=>({value:e,label:r(a.label)}))}),
/* @__PURE__ */a.jsxs(e.Popover,{children:[
/* @__PURE__ */a.jsx(e.PopoverTrigger,{asChild:!0,children:/* @__PURE__ */a.jsxs(e.Button,{variant:"outline",children:[
/* @__PURE__ */a.jsx(m,{})," ",r("Filters"),T>0&&/* @__PURE__ */a.jsx(e.Badge,{variant:"secondary",className:"aia:ml-1 aia:px-1.5",children:T})]})}),
/* @__PURE__ */a.jsxs(e.PopoverContent,{align:"start",className:"aia:flex aia:w-80 aia:flex-col aia:gap-3",children:[
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-1.5",children:[
/* @__PURE__ */a.jsx(e.Label,{htmlFor:"log-user",children:r("Admin")}),
/* @__PURE__ */a.jsx(p,{id:"log-user",label:r("Admin"),value:d.user?String(d.user):null,onChange:e=>N({user:e}),options:g.map(e=>({value:String(e.id),label:e.name}))})]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-1.5",children:[
/* @__PURE__ */a.jsx(e.Label,{htmlFor:"log-model",children:r("Model")}),
/* @__PURE__ */a.jsx(p,{id:"log-model",label:r("Model"),value:d.model,onChange:e=>N({model:e}),options:j.map(e=>({value:e,label:e}))})]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-1.5",children:[
/* @__PURE__ */a.jsx(e.Label,{htmlFor:"log-from",children:r("From")}),
/* @__PURE__ */a.jsx(e.DatePicker,{id:"log-from",className:"aia:max-w-full",value:d.from??null,onChange:e=>N({from:e})})]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-1.5",children:[
/* @__PURE__ */a.jsx(e.Label,{htmlFor:"log-to",children:r("Until")}),
/* @__PURE__ */a.jsx(e.DatePicker,{id:"log-to",className:"aia:max-w-full",value:d.to??null,onChange:e=>N({to:e})})]})]})]}),C&&/* @__PURE__ */a.jsxs(e.Button,{variant:"ghost",size:"sm",onClick:y,children:[
/* @__PURE__ */a.jsx(c,{})," ",r("Clear filters")]})]}),
/* @__PURE__ */a.jsxs(e.Card,{className:"aia:gap-0 aia:overflow-hidden aia:py-0",children:[
/* @__PURE__ */a.jsxs(e.Table,{className:"sunrice-resource-table",role:"table",children:[
/* @__PURE__ */a.jsx(e.TableHeader,{className:"aia:bg-muted/60",role:"rowgroup",children:/* @__PURE__ */a.jsxs(e.TableRow,{className:"aia:hover:bg-transparent",role:"row",children:[
/* @__PURE__ */a.jsx(e.TableHead,{role:"columnheader",children:r("Prompt")}),
/* @__PURE__ */a.jsx(e.TableHead,{role:"columnheader",children:r("Status")}),
/* @__PURE__ */a.jsx(e.TableHead,{role:"columnheader",children:r("Admin")}),
/* @__PURE__ */a.jsx(e.TableHead,{role:"columnheader",children:r("When")}),
/* @__PURE__ */a.jsx(e.TableHead,{role:"columnheader",className:"aia:text-right",children:r("Tokens in / out")}),
/* @__PURE__ */a.jsx(e.TableHead,{role:"columnheader",className:"aia:text-right",children:r("Duration")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{role:"rowgroup",children:[0===h.data.length&&/* @__PURE__ */a.jsx(e.TableRow,{role:"row",className:"aia:hover:bg-transparent",children:/* @__PURE__ */a.jsx(e.TableCell,{role:"cell","data-col":"empty",colSpan:6,className:"aia:py-10 aia:text-center aia:text-muted-foreground",children:C?/* @__PURE__ */a.jsx(e.NothingMatches,{onClear:y}):r("Nothing logged yet.")})}),h.data.map((s,i)=>/* @__PURE__ */a.jsxs(e.TableRow,{role:"row",className:"sunrice-row-in",style:{"--i":i},children:[
/* @__PURE__ */a.jsx(e.TableCell,{role:"cell","data-col":"title",children:/* @__PURE__ */a.jsxs("div",{className:"aia:lg:max-w-96",children:[
/* @__PURE__ */a.jsx(l.Link,{href:`${v}/${s.id}`,className:"aia:block aia:font-medium aia:underline-offset-4 aia:hover:underline aia:max-lg:line-clamp-2 aia:max-lg:[overflow-wrap:anywhere] aia:lg:truncate",children:s.prompt||r("Request #:id",{id:s.id})}),s.reason&&/* @__PURE__ */a.jsx("div",{className:"aia:text-xs aia:whitespace-normal aia:text-muted-foreground",children:s.reason})]})}),
/* @__PURE__ */a.jsx(e.TableCell,{role:"cell","data-col":"field","data-label":r("Status"),children:/* @__PURE__ */a.jsx(o,{status:s.status})}),
/* @__PURE__ */a.jsx(e.TableCell,{role:"cell","data-col":"field","data-label":r("Admin"),children:s.user??"—"}),
/* @__PURE__ */a.jsx(e.TableCell,{role:"cell","data-col":"field","data-label":r("When"),className:"aia:whitespace-nowrap",children:e.formatDateTime(s.created_at)}),
/* @__PURE__ */a.jsxs(e.TableCell,{role:"cell","data-col":"field","data-label":r("Tokens in / out"),className:"aia:text-right aia:whitespace-nowrap",children:[t(s.tokens_in)," / ",t(s.tokens_out)]}),
/* @__PURE__ */a.jsx(e.TableCell,{role:"cell","data-col":"field","data-label":r("Duration"),className:"aia:text-right aia:whitespace-nowrap",children:n(s.latency_ms)})]},s.id))]})]}),
/* @__PURE__ */a.jsx(e.ListFooter,{from:h.from,to:h.to,total:h.total,page:h.page,pages:h.pages,prevUrl:h.prevUrl,nextUrl:h.nextUrl,perPage:{value:h.perPage,options:u,onChange:e=>{b(e),N({per_page:e})}}})]})]})}function p({id:l,label:s,value:t,onChange:i,options:o}){/* @__PURE__ */
return a.jsxs(e.Select,{value:t||u,onValueChange:e=>i(e===u?null:e),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{id:l,className:l?"aia:w-full":"aia:w-auto aia:max-w-full aia:min-w-40","aria-label":s,children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsxs(e.SelectContent,{children:[
/* @__PURE__ */a.jsx(e.SelectItem,{value:u,children:r(":filter: all",{filter:s})}),o.map(l=>/* @__PURE__ */a.jsx(e.SelectItem,{value:l.value,children:l.label},l.value))]})]})}export{x as default};
