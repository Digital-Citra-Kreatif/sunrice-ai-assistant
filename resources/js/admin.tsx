import { definePlugin } from '@imajiner/admin-sdk';
import '../css/admin.css';

definePlugin({
    lazyPages: {
        'AiAssistant/Chat': () => import('./pages/Chat'),
        'AiAssistant/Logs': () => import('./pages/Logs'),
        'AiAssistant/Private': () => import('./pages/Private'),
        'AiAssistant/Usage': () => import('./pages/Usage'),
    },
});
