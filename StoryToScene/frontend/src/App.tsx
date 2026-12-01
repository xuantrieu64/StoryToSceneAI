import { Suspense } from 'react'
import { BrowserRouter } from 'react-router-dom'
import { Toaster } from '@/components/ui/sonner'
import { AppRouter } from '@/routes/AppRouter'

function App() {
  return (
    <BrowserRouter>
      {/* Blog & Quản trị được tải lazy (xem routes/routeConfig.tsx) nên cần Suspense */}
      <Suspense fallback={<div className="min-h-svh bg-white" aria-busy="true" />}>
        <AppRouter />
      </Suspense>
      <Toaster position="top-right" />
    </BrowserRouter>
  )
}

export default App
