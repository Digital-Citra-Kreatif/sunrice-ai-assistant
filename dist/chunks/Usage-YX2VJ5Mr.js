import{u as a,j as e}from"./ui-CuxGDbl5.js";import{a as s,t as i}from"./admin-B0gWS8g5.js";import{c as t,l}from"./lib-L9f8L84c.js";function n({month:n,usage:o,days:c,byUser:m,byModel:h,statuses:u,excluded:x=0}){a.useBreadcrumbs([{label:i("AI assistant"),href:s("ai-assistant")},{label:i("Usage")}]);const{limits:p}=o,j=Math.max(...c.map(a=>a.tokens),1),b=(u.refused??0)+(u.blocked??0);/* @__PURE__ */
return e.jsxs("div",{className:"aia:flex aia:flex-col aia:gap-6",children:[
/* @__PURE__ */e.jsx(a.PageHeader,{title:i("AI usage"),description:i("Tokens and requests used by the AI assistant against the limits in config/ai-assistant.php."),menu:[{label:i("Assistant log"),href:s("ai-assistant/logs")},{label:i("Open the assistant"),href:s("ai-assistant")}]}),
/* @__PURE__ */e.jsxs("div",{className:"aia:grid aia:gap-4 aia:sm:grid-cols-3",children:[
/* @__PURE__ */e.jsx(r,{label:i("Tokens in :month",{month:n}),value:t(o.month.tokens),share:p.monthly_tokens?o.month.tokens/p.monthly_tokens:null,cap:p.monthly_tokens?i("of :cap store-wide",{cap:t(p.monthly_tokens)}):i("no monthly cap")}),
/* @__PURE__ */e.jsx(r,{label:i("Your tokens today"),value:t(o.today.tokens),share:p.user_daily_tokens?o.today.tokens/p.user_daily_tokens:null,cap:p.user_daily_tokens?i("of :cap a day per admin",{cap:t(p.user_daily_tokens)}):i("no daily cap")}),
/* @__PURE__ */e.jsx(r,{label:i("Requests this month"),value:String(o.month.requests),share:null,cap:x>0?i(":n refused or blocked · :excluded reset · :rate a minute per admin",{n:b,excluded:x,rate:p.per_minute}):i(":n refused or blocked · :rate a minute per admin",{n:b,rate:p.per_minute})})]}),
/* @__PURE__ */e.jsxs(a.Card,{children:[
/* @__PURE__ */e.jsx(a.CardHeader,{children:/* @__PURE__ */e.jsx(a.CardTitle,{children:i("Last 30 days")})}),
/* @__PURE__ */e.jsxs(a.CardContent,{children:[
/* @__PURE__ */e.jsx("div",{className:"aia:flex aia:h-40 aia:items-end aia:gap-1",role:"img","aria-label":i("Tokens per day"),children:c.map((a,s)=>/* @__PURE__ */e.jsxs("div",{className:"aia:group aia:relative aia:flex aia:h-full aia:flex-1 aia:items-end",children:[
/* @__PURE__ */e.jsx("div",{className:"sunrice-row-in aia:w-full aia:rounded-t-sm aia:bg-primary/70 aia:transition-colors aia:group-hover:bg-primary",style:{height:`${Math.max(a.tokens>0?3:1,a.tokens/j*100)}%`,"--i":s}}),
/* @__PURE__ */e.jsxs("div",{className:"aia:pointer-events-none aia:absolute aia:bottom-full aia:left-1/2 aia:z-10 aia:mb-1 aia:hidden aia:-translate-x-1/2 aia:whitespace-nowrap aia:rounded-md aia:bg-popover aia:px-2 aia:py-1 aia:text-xs aia:shadow-pop aia:group-hover:block",children:[
/* @__PURE__ */new Date(`${a.date}T00:00:00`).toLocaleDateString(l(),{day:"numeric",month:"short"}),": ",t(a.tokens)," ",i("tokens")," · ",a.requests," ",i("requests")]})]},a.date))}),
/* @__PURE__ */e.jsxs("div",{className:"aia:mt-1 aia:flex aia:justify-between aia:text-xs aia:text-muted-foreground",children:[
/* @__PURE__ */e.jsx("span",{children:c[0]&&/* @__PURE__ */new Date(`${c[0].date}T00:00:00`).toLocaleDateString(l(),{day:"numeric",month:"short"})}),
/* @__PURE__ */e.jsx("span",{children:i("Today")})]})]})]}),
/* @__PURE__ */e.jsxs("div",{className:"aia:grid aia:grid-cols-1 aia:gap-4 aia:lg:grid-cols-2",children:[
/* @__PURE__ */e.jsx(d,{title:i("By admin, this month"),rows:m}),
/* @__PURE__ */e.jsx(d,{title:i("By model, this month"),rows:h})]})]})}function r({label:s,value:i,share:t,cap:l}){const n=null===t?null:Math.min(1,t);/* @__PURE__ */
return e.jsx(a.Card,{children:/* @__PURE__ */e.jsxs(a.CardContent,{className:"aia:pt-5",children:[
/* @__PURE__ */e.jsx("div",{className:"aia:text-sm aia:text-muted-foreground",children:s}),
/* @__PURE__ */e.jsx("div",{className:"sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums",children:i}),null!==n&&/* @__PURE__ */e.jsx("div",{className:"aia:mt-2 aia:h-1.5 aia:rounded-full aia:bg-muted aia:overflow-hidden",children:/* @__PURE__ */e.jsx("div",{className:"aia:h-full aia:rounded-full "+(n>.9?"aia:bg-destructive":n>.7?"aia:bg-amber-500":"aia:bg-primary"),style:{width:100*n+"%"}})}),
/* @__PURE__ */e.jsx("div",{className:"aia:mt-1.5 aia:text-xs aia:text-muted-foreground",children:l})]})})}function d({title:s,rows:l}){/* @__PURE__ */
return e.jsxs(a.Card,{className:"aia:min-w-0",children:[
/* @__PURE__ */e.jsx(a.CardHeader,{children:/* @__PURE__ */e.jsx(a.CardTitle,{children:s})}),
/* @__PURE__ */e.jsx(a.CardContent,{children:/* @__PURE__ */e.jsxs(a.Table,{children:[
/* @__PURE__ */e.jsx(a.TableHeader,{children:/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsx(a.TableHead,{children:i("Name")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:hidden aia:text-right aia:sm:table-cell",children:i("Requests")}),
/* @__PURE__ */e.jsx(a.TableHead,{className:"aia:text-right aia:whitespace-normal",children:i("Tokens in / out")})]})}),
/* @__PURE__ */e.jsxs(a.TableBody,{children:[0===l.length&&/* @__PURE__ */e.jsx(a.TableRow,{children:/* @__PURE__ */e.jsx(a.TableCell,{colSpan:3,className:"aia:py-6 aia:text-center aia:text-muted-foreground",children:i("Nothing yet this month.")})}),l.map(s=>/* @__PURE__ */e.jsxs(a.TableRow,{children:[
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:whitespace-normal aia:[overflow-wrap:anywhere]",children:[s.name,
/* @__PURE__ */e.jsxs("div",{className:"aia:text-xs aia:text-muted-foreground aia:sm:hidden",children:[s.requests," ",i("requests")]})]}),
/* @__PURE__ */e.jsx(a.TableCell,{className:"aia:hidden aia:text-right aia:tabular-nums aia:sm:table-cell",children:s.requests}),
/* @__PURE__ */e.jsxs(a.TableCell,{className:"aia:text-right aia:tabular-nums",children:[t(s.tokens_in)," / ",t(s.tokens_out)]})]},s.name))]})]})})]})}export{n as default};
