import { ImagePlay, UserRoundPlus } from 'lucide-react'
import { AuthIllustration } from '../features/auth/components/AuthIllustration'
import { AuthPanel } from '../features/auth/components/AuthPanel'
import { AuthHeadline, AuthHighlights, Highlight } from '../features/auth/components/AuthShowcase'
import { AuthShell } from '../features/auth/components/AuthShell'
import { AuthSiteHeader } from '../features/auth/components/AuthSiteHeader'
import { RegisterForm } from '../features/auth/components/RegisterForm'
import { useT } from '@/i18n'

/** Trang Đăng ký – /register */
function Register() {
  const p = useT().auth.registerPage
  return (
    <AuthShell
      wideCard
      header={<AuthSiteHeader cta="login" />}
      headline={
        <AuthHeadline
          badgeIcon={UserRoundPlus}
          badge={p.badge}
          title={
            <>
              <span className="block sm:whitespace-nowrap">{p.titleLine1}</span>
              <span className="sm:whitespace-nowrap">
                {p.titleLine2}{' '}
                <Highlight className="inline-block" underlineClassName="left-0 w-full">
                  {p.titleAccent}
                </Highlight>
              </span>
            </>
          }
          description={p.description}
        />
      }
      illustration={<AuthIllustration storyTitle={p.storyTitle} storyIcon={ImagePlay} multilineTitle />}
      card={
        <AuthPanel eyebrow={p.eyebrow} title={p.title} titleId="register-title" compact>
          <RegisterForm />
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

export default Register
