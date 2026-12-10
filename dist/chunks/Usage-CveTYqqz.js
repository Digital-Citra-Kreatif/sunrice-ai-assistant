import{u as a,j as e,m as s,c as i}from"./lib-CaWBGy8a.js";import{a as t,t as l}from"./admin-BQcXeaJR.js";function n({month:n,usage:d,days:c,byUser:h,byModel:m,statuses:u}){a.useBreadcrumbs([{label:l("AI assistant"),href:t("ai-assistant")},{label:l("Usage")}]);const{limits:x}=d,p=Math.max(...c.map(a=>a.cost),1e-6),b=(u.refused??0)+(u.blocked??0);/* @__PURE__ */
return e.jsxs("div",{children:[
/* @__PURE__ */e.jsx(a.PageHeader,{title:l("AI usage and spend"),description:l("Estimated from each model's price per token (config/ai-assistant.php → pricing). The provider's invoice is the real figure."),menu:[{label:l("Assistant log"),href:t("ai-assistant/logs")},{label:l("Open the assistant"),href:t("ai-assistant")}]}),
/* @__PURE__ */e.jsxs("div",{className:"aia:grid aia:gap-4 aia:sm:grid-cols-2 aia:lg:grid-cols-4 aia:mb-4",children:[
/* @__PURE__ */e.jsx(r,{label:l("Spend in :month",{month:n}),value:s(d.month.cost),share:x.monthly_cost?d.month.cost/x.monthly_cost:null,cap:x.monthly_cost?l("of :cap store-wide",{cap:s(x.monthly_cost)}):l("no monthly cap")}),
/* @__PURE__ */e.jsx(r,{label:l("Tokens in :month",{month:n}),value:i(d.month.tokens),share:x.monthly_tokens?d.month.tokens/x.monthly_tokens:null,cap:x.monthly_tokens?l("of :cap store-wide",{cap:i(x.monthly_tokens)}):l("no monthly cap")}),
/* @__PURE__ */e.jsx(r,{label:l("Your spend today"),value:s(d.today.cost),share:x.user_daily_cost?d.today.cost/x.user_daily_cost:null,cap:x.user_daily_cost?l("of :cap a day per admin",{cap:s(x.user_daily_cost)}):l("no daily cap")}),
/* @__PURE__ */e.jsx(r,{label:l("Requests this month"),value:String(d.month.requests),share:null,cap:l(":n refused or blocked · :rate a minute per admin",{n:b,rate:x.per_minute})})]}),
/* @__PURE__ */e.jsxs(a.Card,{className:"aia:mb-4",children:[
/* @__PURE__ */e.jsx(a.CardHeader,{children:/* @__PURE__ */e.jsx(a.CardTitle,{children:l("Last 30 days")})}),
/* @__PURE__ */e.jsxs(a.CardContent,{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:flex aia:h-40 aia:items-end aia:gap-1",role:"img","aria-label":l("Spend per day"),children:c.map((a,t)=>/* @__PURE__ */e.jsxs("div",{className:"aia:group aia:relative aia:flex aia:h-full aia:flex-1 aia:items-end",children:[
/* @__PURE__ */e.jsx("div",{className:"sunrice-row-in aia:w-full aia:rounded-t-sm aia:bg-primary/70 aia:transition-colors aia:group-hover:bg-primary",style:{height:`${Math.max(a.cost>0?3:1,a.cost/p*100)}%`,"--i":t}}),
/* @__PURE__ */e.jsxs("div",{className:"aia:pointer-events-none aia:absolute aia:bottom-full aia:left-1/2 aia:z-10 aia:mb-1 aia:hidden aia:-translate-x-1/2 aia:whitespace-nowrap aia:rounded-md aia:bg-popover aia:px-2 aia:py-1 aia:text-xs aia:shadow-pop aia:group-hover:block",children:[
/* @__PURE__ */new Date(`${a.date}T00:00:00`).toLocaleDateString(void 0,{day:"numeric",month:"short"}),": ",s(a.cost)," · ",i(a.tokens)," ",l("tokens")," · ",a.requests," ",l("requests")]})]},a.date))}),
/* @__PURE__ */e.jsxs("div",{className:"aia:mt-1 aia:flex aia:justify-between aia:text-xs aia:text-muted-foreground",children:[
/* @__PURE__ */e.jsx("span",{children:c[0]&&/* @__PURE__ */new Date(`${c[0].date}T00:00:00`).toLocaleDateString(void 0,{day:"numeric",month:"short"})}),
/* @__PURE__ */e.jsx("span",{children:l("Today")})]})]})]}),
/* @__PURE__ */e.jsxs("div",{className:"aia:grid aia:gap-4 aia:lg:grid-cols-2",children:[
/* @__PURE__ */e.jsx(o,{title:l("By admin, this month"),rows:h}),
/* @__PURE__ */e.jsx(o,{title:l("By model, this month"),rows:m})]})]})}function r({label:s,value:i,share:t,cap:l}){const n=null===t?null:Math.min(1,t);/* @__PURE__ */
return e.jsx(a.Card,{children:/* @__PURE__ */e.jsxs(a.CardContent,{className:"aia:pt-5",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:text-sm aia:text-muted-foreground",children:s}),
/* @__PURE__ */e.jsx("div",{className:"sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums",children:i}),null!==n&&/* @__PURE__ */e.jsx("div",{className:"aia:mt-2 aia:h-1.5 aia:rounded-full aia:bg-muted aia:overflow-hidden",children:/* @__PURE__ */e.jsx("div",{className:"aia:h-full aia:rounded-full "+(n>.9?"aia:bg-destructive":n>.7?"aia:bg-amber-500":"aia:bg-primary"),style:{width:100*n+"%"}})}),
/* @__PURE__ */e.jsx("div",{className:"aia:mt-1.5 aia:text-xs aia:text-muted-foreground",children:l})]})})}function o({title:t,rows:n}){/* @__PURE__ */
return e.jsxs(a.Card,{children:[
/* @__PURE__ */e.jsx(a.CardHeader,{children:/* @__PURE__ */e.jsx(a.CardTitle,{children:t})}),
/* @__PURE__ */e.jsx(a.CardContent,{children:/* @__PURE__ */e.jsxs(a.Table,{children:[
/* @__PURE__ */e.jsx(a.TableHeader,{children:/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableHead,{children:l("Name")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:text-right",children:l("Requests")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:text-right",children:l("Tokens in / out")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:text-right",children:l("Cost")})]})}),
/* @__PURE__ */e.jsxs(a.TableBody,{children:[0===n.length&&/* @__PURE__ */e.jsx(a.TableRow,{children:/* @__PURE__ */e.jsx(a.TableCell,{colSpan:4,className:"aia:py-6 aia:text-center aia:text-muted-foreground",children:l("Nothing yet this month.")})}),n.map(t=>/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:break-all",children:t.name}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:text-right aia:tabular-nums",children:t.requests}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-right aia:tabular-nums",children:[i(t.tokens_in)," / ",i(t.tokens_out)]}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:text-right aia:tabular-nums",children:s(t.cost)})]},t.name))]})]})})]})}export{n as default};
