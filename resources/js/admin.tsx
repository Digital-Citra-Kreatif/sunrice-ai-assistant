import { definePlugin } from '@imajiner/admin-sdk';
import '../css/admin.css';

definePlugin({
    lazyPages: {
        'AiAssistant/Chat': () => import('./pages/Chat'),
        'AiAssistant/Log': () => import('./pages/Log'),
        'AiAssistant/Logs': () => import('./pages/Logs'),
        'AiAssistant/Private': () => import('./pages/Private'),
        'AiAssistant/Usage': () => import('./pages/Usage'),
        'AiCustomers/Chat': () => import('./pages/Customers/Chat'),
        'AiCustomers/People': () => import('./pages/Customers/People'),
        'AiCustomers/Private': () => import('./pages/Private'),
        'AiCustomers/Settings': () => import('./pages/Customers/Settings'),
        'AiCustomers/Usage': () => import('./pages/Customers/Usage'),
        'AiCustomers/Workspaces': () => import('./pages/Customers/Workspaces'),
    },
});
