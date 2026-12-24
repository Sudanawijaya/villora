import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/*.tsx', { eager: true });

void createInertiaApp({
    title: (title) => title + ' · Villora',
    resolve: (name) => pages['./pages/' + name + '.tsx'].default,
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
