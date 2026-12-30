import{u as e,j as a}from"./ui-CuxGDbl5.js";import{t as s,a as l}from"./admin-CE9mPvEr.js";import{r as t}from"./react-BTxj7L55.js";import{m as i,n as r,l as n}from"./lib-mo2MjIJF.js";const c={held:"secondary",settled:"success",failed:"destructive",expired:"secondary"},d="aia:text-right aia:tabular-nums",o="aia:whitespace-normal aia:[overflow-wrap:anywhere]",h="aia:hidden aia:sm:table-cell",m="aia:hidden aia:lg:table-cell";function u({month:u,months:p,currency:g,ceiling:b,used:C,held:T,totals:f,owners:N,log:v}){e.useBreadcrumbs([{label:s("Customer AI usage")}]);const w=e=>t.router.get(l("ai-customers"),{month:u,...e},{preserveScroll:!0}),H=e=>null===e?"—":`${g?`${g} `:""}${e.toLocaleString(n(),{minimumFractionDigits:2,maximumFractionDigits:4})}`,$={held:s("In progress"),settled:s("Done"),failed:s("Failed"),expired:s("Cut off")};/* @__PURE__ */
return a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */a.jsx(e.PageHeader,{title:s("Customer AI usage"),description:s("Credits and costs per customer. What customers write is not shown anywhere.")}),
/* @__PURE__ */a.jsxs(e.Select,{value:u,onValueChange:e=>w({month:e,page:1}),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{className:"aia:w-56","aria-label":s("Month"),children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsx(e.SelectContent,{children:p.map(s=>/* @__PURE__ */a.jsx(e.SelectItem,{value:s,children:i(s)},s))})]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:grid aia:gap-4 aia:lg:grid-cols-3",children:[
/* @__PURE__ */a.jsx(x,{label:s("Credits used"),value:r(C),help:[null!==b&&s("of :limit for all customers",{limit:r(b)}),T>0&&s(":count held for answers that are running",{count:r(T)})]}),
/* @__PURE__ */a.jsx(x,{label:s("Cost"),value:H(f.cost),help:[f.unpriced>0&&s(":count steps have no known cost",{count:r(f.unpriced)})]}),
/* @__PURE__ */a.jsx(x,{label:s("Steps"),value:r(f.steps),help:[f.failed>0&&s(":count failed",{count:r(f.failed)}),f.expired>0&&s(":count cut off, counted in full",{count:r(f.expired)}),f.over>0&&s(":count cost more than expected",{count:r(f.over)})]})]}),
/* @__PURE__ */a.jsxs(e.Card,{children:[
/* @__PURE__ */a.jsxs(e.CardHeader,{children:[
/* @__PURE__ */a.jsx(e.CardTitle,{children:s("Per customer")}),
/* @__PURE__ */a.jsx(e.CardDescription,{children:s("The 50 customers who used the most.")})]}),
/* @__PURE__ */a.jsx(e.CardContent,{children:/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:s("Customer")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:`${d} ${h}`,children:s("Steps")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:d,children:s("Credits")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:d,children:s("Cost")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===N.length&&/* @__PURE__ */a.jsx(j,{columns:4}),N.map(s=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:o,children:s.name}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${d} ${h}`,children:r(s.steps)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:r(s.credits)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:H(s.cost)})]},s.id))]})]})})]}),
/* @__PURE__ */a.jsxs(e.Card,{children:[
/* @__PURE__ */a.jsxs(e.CardHeader,{children:[
/* @__PURE__ */a.jsx(e.CardTitle,{children:s("Steps")}),
/* @__PURE__ */a.jsx(e.CardDescription,{children:s("One answer can take several steps, and each one is a request to the AI provider.")})]}),
/* @__PURE__ */a.jsxs(e.CardContent,{children:[
/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:s("When")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:s("Customer")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:m,children:s("AI model")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:d,children:s("Credits")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:`${d} ${h}`,children:s("Cost")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:m,children:s("Status")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===v.data.length&&/* @__PURE__ */a.jsx(j,{columns:6}),v.data.map(s=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:whitespace-normal aia:sm:whitespace-nowrap",children:null===s.at?"—":e.formatDateTime(s.at)}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:o,children:[s.owner,
/* @__PURE__ */a.jsx("div",{className:"aia:text-xs aia:text-muted-foreground",children:s.workspace}),"settled"!==s.status&&/* @__PURE__ */a.jsx(e.Badge,{variant:c[s.status],className:"aia:mt-1 aia:lg:hidden",children:$[s.status]})]}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${o} ${m}`,children:s.model??"—"}),
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:r(s.credits)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${d} ${h}`,children:H(s.cost)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:m,children:/* @__PURE__ */a.jsx(e.Badge,{variant:c[s.status],children:$[s.status]})})]},s.id))]})]}),v.last_page>1&&/* @__PURE__ */a.jsxs("div",{className:"aia:mt-4 aia:flex aia:items-center aia:justify-end aia:gap-3 aia:text-sm aia:text-muted-foreground",children:[
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:v.current_page<=1,onClick:()=>w({page:v.current_page-1}),children:s("Previous")}),
/* @__PURE__ */a.jsx("span",{children:s("Page :page of :pages",{page:v.current_page,pages:v.last_page})}),
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:v.current_page>=v.last_page,onClick:()=>w({page:v.current_page+1}),children:s("Next")})]})]})]})]})}function x({label:s,value:l,help:t}){/* @__PURE__ */
return a.jsx(e.Card,{children:/* @__PURE__ */a.jsxs(e.CardContent,{className:"aia:pt-5",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:text-sm aia:text-muted-foreground",children:s}),
/* @__PURE__ */a.jsx("div",{className:"sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums",children:l}),t.filter(e=>!1!==e).map(e=>/* @__PURE__ */a.jsx("div",{className:"aia:mt-1.5 aia:text-xs aia:text-muted-foreground",children:e},e))]})})}function j({columns:l}){/* @__PURE__ */
return a.jsx(e.TableRow,{children:/* @__PURE__ */a.jsx(e.TableCell,{colSpan:l,className:"aia:py-6 aia:text-center aia:text-muted-foreground",children:s("Nothing was used in this month.")})})}export{u as default};
