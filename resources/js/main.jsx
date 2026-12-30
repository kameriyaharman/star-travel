import '@fontsource-variable/inter';
import './app.css';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import Guest from './pages/Guest';
import Shell from './Shell';
import { Toasts } from './ui';

// After a new release the old page chunks are gone, so fetch the new page once.
window.addEventListener('vite:preloadError', (e) => {
    if (sessionStorage.getItem('reloaded') === '1') return;
    sessionStorage.setItem('reloaded', '1');
    e.preventDefault();
    window.location.reload();
});

createRoot(document.getElementById('root')).render(<BrowserRouter><Routes><Route path="/q/:token" element={<Guest />} /><Route path="*" element={<Shell />} /></Routes><Toasts /></BrowserRouter>);
