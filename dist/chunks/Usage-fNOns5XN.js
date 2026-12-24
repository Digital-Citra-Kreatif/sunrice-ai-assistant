import{u as e,j as a}from"./ui-CuxGDbl5.js";import{t as s,a as l}from"./admin-DRBe7e92.js";import{r as t}from"./react-BTxj7L55.js";const i=()=>document.documentElement.lang||void 0,r=e=>e.toLocaleString(i()),n=e=>null===e?"—":e.toLocaleString(i(),{minimumFractionDigits:2,maximumFractionDigits:4}),c=e=>/* @__PURE__ */new Date(`${e}-01T12:00:00`).toLocaleDateString(i(),{month:"long",year:"numeric"}),d="aia:text-right aia:tabular-nums",o="aia:whitespace-normal aia:[overflow-wrap:anywhere]",m="aia:hidden aia:sm:table-cell";function h({month:h,months:j,ceiling:p,used:g,held:b,totals:C,owners:T,log:f}){e.useBreadcrumbs([{label:s("Customer AI usage")}]);const N=e=>t.router.get(l("ai-customers"),{month:h,...e},{preserveScroll:!0}),v={held:s("In progress"),settled:s("Done"),failed:s("Failed"),expired:s("Cut off")};/* @__PURE__ */
return a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-4",children:[
/* @__PURE__ */a.jsx(e.PageHeader,{title:s("Customer AI usage"),description:s("Credits and costs per customer. What customers write is not shown anywhere.")}),
/* @__PURE__ */a.jsxs(e.Select,{value:h,onValueChange:e=>N({month:e,page:1}),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{className:"aia:w-56","aria-label":s("Month"),children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsx(e.SelectContent,{children:j.map(s=>/* @__PURE__ */a.jsx(e.SelectItem,{value:s,children:c(s)},s))})]}),
/* @__PURE__ */a.jsxs("div",{className:"aia:grid aia:gap-4 aia:sm:grid-cols-3",children:[
/* @__PURE__ */a.jsx(u,{label:s("Credits used"),value:r(g),help:[null!==p&&s("of :limit for all customers",{limit:r(p)}),b>0&&s(":count held for answers that are running",{count:r(b)})]}),
/* @__PURE__ */a.jsx(u,{label:s("Cost"),value:n(C.cost),help:[C.unpriced>0&&s(":count steps have no known cost",{count:r(C.unpriced)})]}),
/* @__PURE__ */a.jsx(u,{label:s("Steps"),value:r(C.steps),help:[C.failed>0&&s(":count failed",{count:r(C.failed)}),C.expired>0&&s(":count cut off, counted in full",{count:r(C.expired)}),C.over>0&&s(":count cost more than expected",{count:r(C.over)})]})]}),
/* @__PURE__ */a.jsxs(e.Card,{children:[
/* @__PURE__ */a.jsxs(e.CardHeader,{children:[
/* @__PURE__ */a.jsx(e.CardTitle,{children:s("Per customer")}),
/* @__PURE__ */a.jsx(e.CardDescription,{children:s("The 50 customers who used the most.")})]}),
/* @__PURE__ */a.jsx(e.CardContent,{children:/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:s("Customer")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:`${d} ${m}`,children:s("Steps")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:d,children:s("Credits")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:d,children:s("Cost")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===T.length&&/* @__PURE__ */a.jsx(x,{columns:4}),T.map(s=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:o,children:s.name}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${d} ${m}`,children:r(s.steps)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:r(s.credits)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:n(s.cost)})]},s.id))]})]})})]}),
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
/* @__PURE__ */a.jsx(e.TableHead,{className:`${d} ${m}`,children:s("Cost")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:m,children:s("Status")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===f.data.length&&/* @__PURE__ */a.jsx(x,{columns:6}),f.data.map(s=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:whitespace-normal aia:sm:whitespace-nowrap",children:null===s.at?"—":new Date(s.at).toLocaleString(i(),{day:"numeric",month:"short",hour:"2-digit",minute:"2-digit"})}),
/* @__PURE__ */a.jsxs(e.TableCell,{className:o,children:[s.owner,
/* @__PURE__ */a.jsx("div",{className:"aia:text-xs aia:text-muted-foreground",children:s.workspace}),"settled"!==s.status&&/* @__PURE__ */a.jsx(e.Badge,{variant:"outline",className:"aia:mt-1 aia:sm:hidden",children:v[s.status]})]}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${o} ${m}`,children:s.model??"—"}),
/* @__PURE__ */a.jsx(e.TableCell,{className:d,children:r(s.credits)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${d} ${m}`,children:n(s.cost)}),
/* @__PURE__ */a.jsx(e.TableCell,{className:m,children:/* @__PURE__ */a.jsx(e.Badge,{variant:"settled"===s.status?"secondary":"outline",children:v[s.status]})})]},s.id))]})]}),f.last_page>1&&/* @__PURE__ */a.jsxs("div",{className:"aia:mt-4 aia:flex aia:items-center aia:justify-end aia:gap-3 aia:text-sm aia:text-muted-foreground",children:[
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:f.current_page<=1,onClick:()=>N({page:f.current_page-1}),children:s("Previous")}),
/* @__PURE__ */a.jsx("span",{children:s("Page :page of :pages",{page:f.current_page,pages:f.last_page})}),
/* @__PURE__ */a.jsx(e.Button,{variant:"outline",size:"sm",disabled:f.current_page>=f.last_page,onClick:()=>N({page:f.current_page+1}),children:s("Next")})]})]})]})]})}function u({label:s,value:l,help:t}){/* @__PURE__ */
return a.jsx(e.Card,{children:/* @__PURE__ */a.jsxs(e.CardContent,{className:"aia:pt-5",children:[
/* @__PURE__ */a.jsx("div",{className:"aia:text-sm aia:text-muted-foreground",children:s}),
/* @__PURE__ */a.jsx("div",{className:"sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums",children:l}),t.filter(e=>!1!==e).map(e=>/* @__PURE__ */a.jsx("div",{className:"aia:mt-1.5 aia:text-xs aia:text-muted-foreground",children:e},e))]})})}function x({columns:l}){/* @__PURE__ */
return a.jsx(e.TableRow,{children:/* @__PURE__ */a.jsx(e.TableCell,{colSpan:l,className:"aia:py-6 aia:text-center aia:text-muted-foreground",children:s("Nothing was used in this month.")})})}export{h as default};
