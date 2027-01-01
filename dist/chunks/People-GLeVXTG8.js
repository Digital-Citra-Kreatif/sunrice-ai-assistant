import{u as e,j as a}from"./ui-CuxGDbl5.js";import{a as s,t as l}from"./admin-SzE3U27n.js";import{r}from"./react-BTxj7L55.js";import{m as i,n as t}from"./lib-Cfgu8B-C.js";function n({workspace:n,month:c,months:o,people:d,total:h}){e.useBreadcrumbs([{label:l("AI assistant"),href:s("assistant")},{label:l("Workspaces"),href:s("assistant/workspaces")},{label:n.name}]);const m="aia:text-right aia:tabular-nums";/* @__PURE__ */
return a.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-4",children:[
/* @__PURE__ */a.jsx(e.PageHeader,{title:/* @__PURE__ */a.jsx("span",{className:"aia:[overflow-wrap:anywhere]",children:n.name}),back:{href:s("assistant/workspaces"),label:l("Workspaces")},description:l("Your AI credits, by who used them. You can't see what anyone asked.")}),
/* @__PURE__ */a.jsxs(e.Select,{value:c,onValueChange:e=>r.router.get(s(`assistant/workspaces/${n.id}/usage`),{month:e},{preserveScroll:!0}),children:[
/* @__PURE__ */a.jsx(e.SelectTrigger,{className:"aia:w-56","aria-label":l("Month"),children:/* @__PURE__ */a.jsx(e.SelectValue,{})}),
/* @__PURE__ */a.jsx(e.SelectContent,{children:o.map(s=>/* @__PURE__ */a.jsx(e.SelectItem,{value:s,children:i(s)},s))})]}),
/* @__PURE__ */a.jsx(e.Card,{children:/* @__PURE__ */a.jsx(e.CardContent,{className:"aia:pt-2",children:/* @__PURE__ */a.jsxs(e.Table,{children:[
/* @__PURE__ */a.jsx(e.TableHeader,{children:/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableHead,{children:l("Member")}),
/* @__PURE__ */a.jsx(e.TableHead,{className:m,children:l("Credits")})]})}),
/* @__PURE__ */a.jsxs(e.TableBody,{children:[0===d.length&&/* @__PURE__ */a.jsx(e.TableRow,{children:/* @__PURE__ */a.jsx(e.TableCell,{colSpan:2,className:"aia:py-6 aia:text-center aia:text-muted-foreground",children:l("Nothing was used in this month.")})}),d.map((s,l)=>/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:whitespace-normal aia:[overflow-wrap:anywhere]",children:s.name}),
/* @__PURE__ */a.jsx(e.TableCell,{className:m,children:t(s.credits)})]},l)),d.length>1&&/* @__PURE__ */a.jsxs(e.TableRow,{children:[
/* @__PURE__ */a.jsx(e.TableCell,{className:"aia:font-medium",children:l("Total")}),
/* @__PURE__ */a.jsx(e.TableCell,{className:`${m} aia:font-medium`,children:t(h)})]})]})]})})})]})}export{n as default};
