import { definePlugin } from '@imajiner/admin-sdk';
import '../css/admin.css';

definePlugin({
    lazyPages: {
        'AiAssistant/Chat': () => import('./pages/Chat'),
        'AiAssistant/Logs': () => import('./pages/Logs'),
        'AiAssistant/Private': () => import('./pages/Private'),
        'AiAssistant/Usage': () => import('./pages/Usage'),
        'AiCustomers/Private': () => import('./pages/Private'),
        'AiCustomers/Settings': () => import('./pages/Customers/Settings'),
        'AiCustomers/Usage': () => import('./pages/Customers/Usage'),
        'AiCustomers/Workspaces': () => import('./pages/Customers/Workspaces'),
    },
});
