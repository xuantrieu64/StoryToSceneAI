import { Sparkles } from 'lucide-react'
import { AuthIllustration } from '../features/auth/components/AuthIllustration'
import { AuthPanel } from '../features/auth/components/AuthPanel'
import { AuthHeadline, AuthHighlights, Highlight } from '../features/auth/components/AuthShowcase'
import { AuthShell } from '../features/auth/components/AuthShell'
import { AuthSiteHeader } from '../features/auth/components/AuthSiteHeader'
import { LoginForm } from '../features/auth/components/LoginForm'
import { useT } from '@/i18n'

/** Trang Đăng nhập – /login */
function Login() {
  const p = useT().auth.loginPage
  return (
    <AuthShell
      header={<AuthSiteHeader cta="register" />}
      headline={
        <AuthHeadline
          badgeIcon={Sparkles}
          badge={p.badge}
          title={
            <>
              <span className="sm:whitespace-nowrap">{p.titleLead}</span>
              <Highlight className="block" underlineClassName="left-[38%] w-[62%]">
                StoryToScene
              </Highlight>
            </>
          }
          description={p.description}
        />
      }
      illustration={<AuthIllustration />}
      card={
        <AuthPanel eyebrow={p.eyebrow} title={p.title} titleId="login-title">
          <LoginForm />
        </AuthPanel>
      }
      highlights={
        <AuthHighlights
          benefits={p.benefits}
        />
      }
    />
  )
}

export default Login
