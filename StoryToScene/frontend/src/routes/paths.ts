export const paths = {
  home: '/',
  login: '/login',
  register: '/register',
  dashboard: '/dashboard',
  accountSecurity: '/account/security',
  tutorials: '/tutorials',
  upgrade: '/upgrade',
  /** Thanh toán gói: /checkout?plan=<code> (giao diện mô phỏng, chưa nối cổng thanh toán). */
  checkout: '/checkout',
  checkoutPlan: (planCode: string) => `/checkout?plan=${encodeURIComponent(planCode)}`,
  forbidden: '/403',
  projectOverview: (projectId: string) => `/projects/${projectId}`,
  projectStory: (projectId: string) => `/projects/${projectId}/story`,
  projectStoryboard: (projectId: string) => `/projects/${projectId}/storyboard`,
  projectScriptAssistant: (projectId: string) => `/projects/${projectId}/script-assistant`,
  projectScripts: (projectId: string) => `/projects/${projectId}/scripts`,
  scriptEditor: (projectId: string, scriptId: string) =>
    `/projects/${projectId}/scripts/${scriptId}`,
  projectCharacters: (projectId: string) => `/projects/${projectId}/characters`,
  characterDetail: (projectId: string, characterId: string) =>
    `/projects/${projectId}/characters/${characterId}`,
  createVisualStyle: '/visual-styles/create',
  createStorytellingStyle: '/storytelling-styles/create',
} as const