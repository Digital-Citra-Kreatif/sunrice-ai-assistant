import{u as e,j as a}from"./ui-CuxGDbl5.js";import{t as s,a as l}from"./admin-DkVtQw0t.js";import{r as t}from"./react-BTxj7L55.js";import{m as i,n as r,l as n}from"./lib-CqT9Uuag.js";const c="aia:text-right aia:tabular-nums",d="aia:whitespace-normal aia:[overflow-wrap:anywhere]",o="aia:hidden aia:sm:table-cell",h="aia:hidden aia:lg:table-cell";function u({month:u,months:j,currency:p,ceiling:g,used:b,held:C,totals:T,owners:f,log:N}){e.useBreadcrumbs([{label:s("Customer AI usage")}]);const v=e=>t.router.get(l("ai-customers"),{month:u,...e},{preserveScroll:!0}),w=e=>null===e?"—":`${p?`${p} `:""}${e.toLocaleString(n(),{minimumFractionDigits:2,maximumFractionDigits:4})}`,H={held:s("In progress"),settled:s("Done"),failed:s("Failed"),expired:s("Cut off")};/* @__PURE__ */
return a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */a.jsx(e.PageHeader,{title:s("Customer AI usage"),description:s("Credits and costs per customer. What customers write is not shown anywhere.")}),
/* @__PURE__ */a.jsxs(e.Select,{value:u,onValueChange:e=>v({month:e,page:1}),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{className:"aia:w-56","aria-label":s("Month"),children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsx(e.SelectContent,{children:j.map(s=>/* @__PURE__ */a.jsx(e.SelectItem,{value:s,children:i(s)},s))})]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:grid aia:gap-4 aia:lg:grid-cols-3",children:[
/* @__PURE__ */a.jsx(m,{label:s("Credits used"),value:r(b),help:[null!==g&&s("of :limit for all customers",{limit:r(g)}),C>0&&s(":count held for answers that are running",{count:r(C)})]}),
/* @__PURE__ */a.jsx(m,{label:s("Cost"),value:w(T.cost),help:[T.unpriced>0&&s(":count steps have no known cost",{count:r(T.unpriced)})]}),
/* @__PURE__ */a.jsx(m,{label:s("Steps"),value:r(T.steps),help:[T.failed>0&&s(":count failed",{count:r(T.failed)}),T.expired>0&&s(":count cut off, counted in full",{count:r(T.expired)}),T.over>0&&s(":count cost more than expected",{count:r(T.over)})]})]}),
/* @__PURE__ */a.jsxs(e.Card,{children:[
/* @__PURE__ */a.jsxs(e.CardHeader,{children:[
/* @__PURE__ */a.jsx(e.CardTitle,{children:s("Per customer")}),
/* @__PURE__ */a.jsx(e.CardDescription,{children:s("The 50 customers who used the most.")})]}),
/* @__PURE__ */a.jsx(e.CardContent,{children:/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:s("Customer")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:`${c} ${o}`,children:s("Steps")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:c,children:s("Credits")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:c,children:s("Cost")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===f.length&&/* @__PURE__ */a.jsx(x,{columns:4}),f.map(s=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:s.name}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${c} ${o}`,children:r(s.steps)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:c,children:r(s.credits)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:c,children:w(s.cost)})]},s.id))]})]})})]}),
/* @__PURE__ */a.jsxs(e.Card,{children:[
/* @__PURE__ */a.jsxs(e.CardHeader,{children:[
/* @__PURE__ */a.jsx(e.CardTitle,{children:s("Steps")}),
/* @__PURE__ */a.jsx(e.CardDescription,{children:s("One answer can take several steps, and each one is a request to the AI provider.")})]}),
/* @__PURE__ */a.jsxs(e.CardContent,{children:[
/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:s("When")}),
/* @__PURE__ */a.jsx(e.TableHead,{children:s("Customer")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:h,children:s("AI model")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:c,children:s("Credits")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:`${c} ${o}`,children:s("Cost")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:h,children:s("Status")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===N.data.length&&/* @__PURE__ */a.jsx(x,{columns:6}),N.data.map(s=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:whitespace-normal aia:sm:whitespace-nowrap",children:null===s.at?"—":new Date(s.at).toLocaleString(n(),{day:"numeric",month:"short",hour:"2-digit",minute:"2-digit"})}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:d,children:[s.owner,
/* @__PURE__ */a.jsx("div",{className:"aia:text-xs aia:text-muted-foreground",children:s.workspace}),"settled"!==s.status&&/* @__PURE__ */a.jsx(e.Badge,{variant:"outline",className:"aia:mt-1 aia:lg:hidden",children:H[s.status]})]}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${d} ${h}`,children:s.model??"—"}),
/* @__PURE__ */a.jsx(e.TableCell,{className:c,children:r(s.credits)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${c} ${o}`,children:w(s.cost)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:h,children:/* @__PURE__ */a.jsx(e.Badge,{variant:"settled"===s.status?"secondary":"outline",children:H[s.status]})})]},s.id))]})]}),N.last_page>1&&/* @__PURE__ */a.jsxs("div",{className:"aia:mt-4 aia:flex aia:items-center aia:justify-end aia:gap-3 aia:text-sm aia:text-muted-foreground",children:[
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:N.current_page<=1,onClick:()=>v({page:N.current_page-1}),children:s("Previous")}),
/* @__PURE__ */a.jsx("span",{children:s("Page :page of :pages",{page:N.current_page,pages:N.last_page})}),
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:N.current_page>=N.last_page,onClick:()=>v({page:N.current_page+1}),children:s("Next")})]})]})]})]})}function m({label:s,value:l,help:t}){/* @__PURE__ */
return a.jsx(e.Card,{children:/* @__PURE__ */a.jsxs(e.CardContent,{className:"aia:pt-5",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:text-sm aia:text-muted-foreground",children:s}),
/* @__PURE__ */a.jsx("div",{className:"sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums",children:l}),t.filter(e=>!1!==e).map(e=>/* @__PURE__ */a.jsx("div",{className:"aia:mt-1.5 aia:text-xs aia:text-muted-foreground",children:e},e))]})})}function x({columns:l}){/* @__PURE__ */
return a.jsx(e.TableRow,{children:/* @__PURE__ */a.jsx(e.TableCell,{colSpan:l,className:"aia:py-6 aia:text-center aia:text-muted-foreground",children:s("Nothing was used in this month.")})})}export{u as default};
