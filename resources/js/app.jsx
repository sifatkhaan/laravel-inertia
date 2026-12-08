import './bootstrap';
import '../css/app.css'
import { createInertiaApp } from '@inertiajs/react'
import { createRoot } from 'react-dom/client'
import Layout from './Layouts/Layout';
import AdminLayout from './Layouts/AdminLayout';
import { ConfigProvider } from 'antd';
import { antdTheme } from './lib/antdTheme';

// Pages are loaded lazily so each page ships as its own chunk.
const pages = import.meta.glob('./Pages/**/*.jsx')

createInertiaApp({
  title: title => title ? `${title} - Borno Bilash` : 'Borno Bilash',
  resolve: async name => {
    const importPage = pages[`./Pages/${name}.jsx`]
    if (!importPage) {
      throw new Error(`Page not found: ${name}`)
    }
    const page = await importPage()

    page.default.layout = page.default.layout || ((page) => {
      if (name.startsWith('Admin/')) {
        return <AdminLayout>{page}</AdminLayout>
      }
      return <Layout>{page}</Layout>
    });
    return page;
  },
  setup({ el, App, props }) {
    createRoot(el).render(
      <ConfigProvider theme={antdTheme}>
        <App {...props} />
      </ConfigProvider>
    )
  },
  progress: {
    color: '#C46A4A',
    showSpinner: true
  }
})
