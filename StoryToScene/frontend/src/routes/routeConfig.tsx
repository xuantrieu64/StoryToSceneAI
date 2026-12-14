import { lazy, type ComponentType } from 'react'
import Home from '@/Page/Home'
import { paths } from './paths'

// Tải theo nhu cầu (route-level code splitting) giúp gói JS ban đầu nhẹ và vào trang chủ cực nhanh.
const Tutorials = lazy(() => import('@/Page/Tutorials'))
const Login = lazy(() => import('@/Page/Login'))
const Register = lazy(() => import('@/Page/Register'))
const Dashboard = lazy(() => import('@/Page/Dashboard'))
const AccountSecurity = lazy(() => import('@/Page/AccountSecurity'))
const Upgrade = lazy(() => import('@/Page/Upgrade'))
const Checkout = lazy(() => import('@/Page/Checkout'))
const ProjectOverview = lazy(() => import('@/Page/ProjectOverview'))
const ProjectStory = lazy(() => import('@/Page/ProjectStory'))
const ProjectStoryboard = lazy(() => import('@/Page/ProjectStoryboard'))
const ScriptAssistant = lazy(() => import('@/Page/ScriptAssistant'))
const ProjectScripts = lazy(() => import('@/Page/ProjectScripts'))
const ScriptEditorPage = lazy(() => import('@/Page/ScriptEditorPage'))
const ProjectCharacters = lazy(() => import('@/Page/ProjectCharacters'))
const CharacterDetailPage = lazy(() => import('@/Page/CharacterDetailPage'))
const CreateVisualStylePage = lazy(() => import('@/Page/CreateVisualStylePage'))
const CreateStorytellingStylePage = lazy(() => import('@/Page/CreateStorytellingStyle'))
const StatusPage = lazy(() => import('@/Page/StatusPage'))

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

const StoryboardFrames = () => <ProjectStoryboard mode="frames" />
const StoryboardVoice = () => <ProjectStoryboard mode="voice" />
const StoryboardVideo = () => <ProjectStoryboard mode="video" />
const ForbiddenPage = () => <StatusPage code={403} />
const NotFoundPage = () => <StatusPage code={404} />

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
  { path: paths.checkout, element: Checkout, access: 'protected' },
  { path: '/projects/:projectId', element: ProjectOverview, access: 'protected' },
  { path: '/projects/:projectId/story', element: ProjectStory, access: 'protected' },
  { path: '/projects/:projectId/storyboard', element: ProjectStoryboard, access: 'protected' },
  { path: '/projects/:projectId/script-assistant', element: ScriptAssistant, access: 'protected' },
  { path: '/projects/:projectId/scripts', element: ProjectScripts, access: 'protected' },
  { path: '/projects/:projectId/scripts/:scriptId', element: ScriptEditorPage, access: 'protected' },
  { path: '/projects/:projectId/characters', element: ProjectCharacters, access: 'protected' },
  { path: '/projects/:projectId/characters/:characterId', element: CharacterDetailPage, access: 'protected' },
  { path: '/projects/:projectId/frames', element: StoryboardFrames, access: 'protected' },
  { path: '/projects/:projectId/voice', element: StoryboardVoice, access: 'protected' },
  { path: '/projects/:projectId/video', element: StoryboardVideo, access: 'protected' },
  { path: '/blog', element: BlogList, access: 'public' },
  { path: '/blog/:slug', element: BlogPost, access: 'public' },
  { path: '/admin/login', element: AdminLogin, access: 'public' },
  { path: '/admin', element: adminOnly(AdminPosts), access: 'public' },
  { path: '/admin/blog', element: adminOnly(AdminPosts), access: 'public' },
  { path: '/admin/blog/new', element: adminOnly(AdminPostEditor), access: 'public' },
  { path: '/admin/blog/:postId/edit', element: adminOnly(AdminPostEditor), access: 'public' },
  { path: '/admin/blog/taxonomies', element: adminOnly(AdminTaxonomies), access: 'public' },
  { path: paths.createVisualStyle, element: CreateVisualStylePage, access: 'public' },
  { path: paths.createStorytellingStyle, element: CreateStorytellingStylePage, access: 'public' },
  { path: paths.forbidden, element: ForbiddenPage, access: 'public' },
]

if (import.meta.env.DEV) {
  const Smoke = lazy(() => import('@/dev/Smoke').then((m) => ({ default: m.Smoke })))
  routes.push({ path: '/dev/smoke', element: Smoke, access: 'public' })
}

routes.push({ path: '*', element: NotFoundPage, access: 'public' })

export default routes
