import { lazy, type ComponentType } from 'react'
import CharacterDetailPage from '@/Page/CharacterDetailPage'
import Dashboard from '@/Page/Dashboard'
import Home from '@/Page/Home'
import Login from '@/Page/Login'
import ProjectCharacters from '@/Page/ProjectCharacters'
import ProjectOverview from '@/Page/ProjectOverview'
import ProjectScripts from '@/Page/ProjectScripts'
import ProjectStory from '@/Page/ProjectStory'
import ProjectStoryboard from '@/Page/ProjectStoryboard'
import Register from '@/Page/Register'
import ScriptAssistant from '@/Page/ScriptAssistant'
import ScriptEditorPage from '@/Page/ScriptEditorPage'
import Tutorials from '@/Page/Tutorials'
import Upgrade from '@/Page/Upgrade'
import AccountSecurity from '@/Page/AccountSecurity'
import { Smoke } from '@/dev/Smoke'
import StatusPage from '@/Page/StatusPage'
import { paths } from './paths'
import CreateVisualStylePage from '@/Page/CreateVisualStylePage'
import CreateStorytellingStylePage from '@/Page/CreateStorytellingStyle'

// Blog & Quản trị: tải theo nhu cầu (không làm nặng bundle của các trang khác)
const BlogList = lazy(() => import('@/Page/BlogList'))
const BlogPost = lazy(() => import('@/Page/BlogPost'))
const AdminLogin = lazy(() => import('@/Page/admin/AdminLogin'))
const AdminPosts = lazy(() => import('@/Page/admin/AdminPosts'))
const AdminPostEditor = lazy(() => import('@/Page/admin/AdminPostEditor'))
const AdminTaxonomies = lazy(() => import('@/Page/admin/AdminTaxonomies'))
const RequireAdmin = lazy(() =>
  import('@/features/admin/components/RequireAdmin').then((m) => ({ default: m.RequireAdmin })),
)

/** Khu quản trị dùng phiên Sanctum riêng (RequireAdmin), không dùng ProtectedRoute. */
const adminOnly = (Page: ComponentType) => () => (
  <RequireAdmin>
    <Page />
  </RequireAdmin>
)

export type RouteAccess = 'public' | 'guestOnly' | 'protected'

export type RouteConfig = {
  path: string
  element: ComponentType
  access: RouteAccess
  roles?: readonly string[]
}

const routes: RouteConfig[] = [
  { path: paths.home, element: Home, access: 'public' },
  { path: paths.tutorials, element: Tutorials, access: 'public' },
  { path: paths.login, element: Login, access: 'guestOnly' },
  { path: paths.register, element: Register, access: 'guestOnly' },
  { path: paths.dashboard, element: Dashboard, access: 'protected' },
  { path: paths.accountSecurity, element: AccountSecurity, access: 'protected' },
  { path: paths.upgrade, element: Upgrade, access: 'protected' },
  { path: '/projects/:projectId', element: ProjectOverview, access: 'protected' },
  { path: '/projects/:projectId/story', element: ProjectStory, access: 'protected' },
  { path: '/projects/:projectId/storyboard', element: ProjectStoryboard, access: 'protected' },
  { path: '/projects/:projectId/script-assistant', element: ScriptAssistant, access: 'protected' },
  { path: '/projects/:projectId/scripts', element: ProjectScripts, access: 'protected' },
  { path: '/projects/:projectId/scripts/:scriptId', element: ScriptEditorPage, access: 'protected' },
  { path: '/projects/:projectId/characters', element: ProjectCharacters, access: 'protected' },
  { path: '/projects/:projectId/characters/:characterId', element: CharacterDetailPage, access: 'protected' },
  { path: '/projects/:projectId/frames', element: () => <ProjectStoryboard mode="frames" />, access: 'protected' },
  { path: '/projects/:projectId/voice', element: () => <ProjectStoryboard mode="voice" />, access: 'protected' },
  { path: '/projects/:projectId/video', element: () => <ProjectStoryboard mode="video" />, access: 'protected' },
  { path: '/blog', element: BlogList, access: 'public' },
  { path: '/blog/:slug', element: BlogPost, access: 'public' },
  { path: '/admin/login', element: AdminLogin, access: 'public' },
  { path: '/admin', element: adminOnly(AdminPosts), access: 'public' },
  { path: '/admin/blog', element: adminOnly(AdminPosts), access: 'public' },
  { path: '/admin/blog/new', element: adminOnly(AdminPostEditor), access: 'public' },
  { path: '/admin/blog/:postId/edit', element: adminOnly(AdminPostEditor), access: 'public' },
  { path: '/admin/blog/taxonomies', element: adminOnly(AdminTaxonomies), access: 'public' },
  { path: paths.forbidden, element: () => <StatusPage code={403} />, access: 'public' },
  { path: '*', element: () => <StatusPage code={404} />, access: 'public' },
  { path: paths.createVisualStyle, element: CreateVisualStylePage, access: 'public' },
  { path: paths.createStorytellingStyle, element: CreateStorytellingStylePage, access: 'public' },
]

if (import.meta.env.DEV) {
  routes.splice(-2, 0, { path: '/dev/smoke', element: Smoke, access: 'public' })
}

export default routes