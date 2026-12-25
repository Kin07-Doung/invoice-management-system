import { lazy, Suspense, type ReactNode } from 'react'
import { MutationCache, QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { AuthProvider, useAuth } from './context/AuthContext'
import OfficeLayout from './layouts/OfficeLayout'
import LoginPage from './pages/LoginPage'
import DriverAppPage from './pages/driver/DriverAppPage'
import DashboardPage from './pages/office/DashboardPage'
import UploadsPage from './pages/office/UploadsPage'
import InvoicesPage from './pages/office/InvoicesPage'
import BoardPage from './pages/office/BoardPage'
import PlanningPage from './pages/office/PlanningPage'
import TripsPage from './pages/office/TripsPage'
import ExceptionsPage from './pages/office/ExceptionsPage'
import HandoversPage from './pages/office/HandoversPage'
import MasterDataPage from './pages/office/MasterDataPage'
import AlertsPage from './pages/office/AlertsPage'
import SettingsPage from './pages/office/SettingsPage'
import UsersPage from './pages/office/UsersPage'
import ProfilePage from './pages/office/ProfilePage'
import ReportsPage from './pages/office/ReportsPage'

/** Loaded on demand: the map library is only downloaded when the map page opens. */
const DeliveryMapPage = lazy(() => import('./pages/office/DeliveryMapPage'))
import { Loading } from './components/ui'
import { Toaster } from './components/Toaster'
import { apiErrorMessage } from './lib/api'
import { toast } from './lib/toast'

const queryClient = new QueryClient({
  // Every failed save/delete also pops up: the error box on the page can be scrolled out of view.
  mutationCache: new MutationCache({ onError: (error) => toast.error(apiErrorMessage(error)) }),
  defaultOptions: {
    queries: {
      retry: 1,
      refetchOnWindowFocus: false,
    },
  },
})

function ProtectedOffice({ children }: { children: ReactNode }) {
  const { user, loading } = useAuth()
  if (loading) return <Loading label="Checking your session…" />
  if (!user) return <Navigate to="/login" replace />
  const driverOnly = user.roles.length === 1 && user.roles[0] === 'driver'
  if (driverOnly) return <Navigate to="/driver" replace />
  return <>{children}</>
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <BrowserRouter>
          <Routes>
            <Route path="/" element={<Navigate to="/app/dashboard" replace />} />
            <Route path="/login" element={<LoginPage />} />
            <Route path="/driver" element={<DriverAppPage />} />
            <Route
              path="/app"
              element={(
                <ProtectedOffice>
                  <OfficeLayout />
                </ProtectedOffice>
              )}
            >
              <Route index element={<Navigate to="/app/dashboard" replace />} />
              <Route path="dashboard" element={<DashboardPage />} />
              <Route path="uploads" element={<UploadsPage />} />
              <Route path="invoices" element={<InvoicesPage />} />
              <Route path="board" element={<BoardPage />} />
              <Route path="planning" element={<PlanningPage />} />
              <Route path="trips" element={<TripsPage />} />
              <Route path="map" element={<Suspense fallback={<Loading label="Loading map…" />}><DeliveryMapPage /></Suspense>} />
              <Route path="exceptions" element={<ExceptionsPage />} />
              <Route path="handovers" element={<HandoversPage />} />
              <Route path="master" element={<MasterDataPage />} />
              <Route path="alerts" element={<AlertsPage />} />
              <Route path="settings" element={<SettingsPage />} />
              <Route path="users" element={<UsersPage />} />
              <Route path="profile" element={<ProfilePage />} />
              <Route path="reports" element={<ReportsPage />} />
            </Route>
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </BrowserRouter>
      </AuthProvider>
      <Toaster />
    </QueryClientProvider>
  )
}
