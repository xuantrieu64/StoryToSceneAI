import type { Messages } from '@/i18n'

export const home: Messages['home'] = {
  header: {
    homeTop: 'StoryToScene – back to top',
    mainNav: 'Main navigation',
    compactNav: 'Navigation (compact)',
    myProjects: 'My projects',
    login: 'Log in',
    tryFree: 'Try it free',
  },
  nav: {
    pipeline: 'How it works',
    genres: 'Genres',
    pricing: 'Pricing',
    faq: 'FAQ',
    tutorials: 'Tutorials',
    blog: 'Blog',
  },
  ticker: {
    titleLine1: 'Scenes generated',
    titleLine2: 'today:',
    scenes: [
      { genre: 'Period drama', title: 'Dynasty of Blood', stats: '14 scenes • 4k words' },
      { genre: 'Mystery', title: 'The Missing Night', stats: '9 scenes • 3k words' },
      { genre: 'Romance', title: 'A Summer Promise', stats: '12 scenes • 5k words' },
    ],
  },
  hero: {
    badge: '12 genres • 18 Auteur visual styles',
    titleLead: 'Turn stories into',
    titleAccent: 'short film scripts',
    description:
      'Paste a chapter and AI analyzes the setting, extracts the key story beats and generates a Hollywood-standard shooting script for directors, screenwriters and independent film crews.',
    primaryCta: 'Start your free trial',
    secondaryCta: 'See a sample script',
    trust: ['No credit card required', 'First 3 chapters free', 'Final Draft (.FDX) ready'],
  },
  terminal: {
    figureLabel: 'Studio preview: AI analyzing a shot and writing the script',
    dramaRatioLabel: 'Drama ratio',
    dramaRatioMeter: 'Drama ratio',
    shot: 'SHOT 04.B - MEDIUM CLOSE-UP',
    shotNote: 'Rain-soaked neon light • Dutch Angle',
    match: '92% Match',
    pace: 'Pace: Urgent',
    conflict: 'Conflict: Level 4 (Climax)',
    scene: 'SCENE 01: INT. DETECTIVE OFFICE - NIGHT',
    action:
      'Rain lashes the fourth-floor window. Cigarette smoke curls in blue ribbons around a yellowed desk lamp. MINH (45, worn to the bone) presses a magnifying glass against a crime-scene photo.',
    character: 'MINH',
    parenthetical: '(whispering, eyes fixed on the bloodstain)',
    dialogue: '"Whoever did this... is not of this world."',
    extract: 'Extracted: 14 close-ups, 6 angled shots',
  },
  genres: {
    eyebrow: 'Studio presets • 08 core genres',
    title: 'A home for every cinematic story',
    description:
      'Pick a visual style and storytelling direction. Studio automatically tunes camera angles, lighting and dialogue to suit each genre.',
    items: [
      { tag: 'Countryside wit', title: 'Slice-of-life comedy', description: 'Fast pacing and witty dialogue that capture everyday moments full of laughter.', lens: '18 lens styles' },
      { tag: 'School-days diary', title: 'Nostalgic youth', description: 'Bright and airy, with sun-kissed angles that capture the thrill of first love.', lens: 'Soft pastel tones' },
      { tag: 'Family bonds', title: 'Warm family drama', description: 'Simple affection around the family dinner table, with quiet, emotionally rich cuts.', lens: 'Warm golden light' },
      { tag: 'Royal court epic', title: 'Heroic epic', description: 'Lavish imperial costumes and majestic settings captured in sweeping wide shots.', lens: 'Anamorphic wide' },
      { tag: 'Folk horror', title: 'Supernatural horror', description: 'Folklore mysteries, creeping darkness, ragged breathing and chilling echoes.', lens: 'Low-Key Chiaroscuro' },
      { tag: 'Swordplay in the rain', title: 'High-octane action', description: 'Relentless motion, flying sparks and clashing steel, with breathtaking tilted camera moves.', lens: 'Shaky-Cam Dynamic' },
      { tag: 'Neo-noir mystery', title: 'Gripping mystery', description: 'Murky clues, flickering light through the blinds and twists you never see coming.', lens: 'Noir Shadow & Slits' },
      { tag: 'Cosmic fantasy', title: 'Xianxia fantasy', description: 'Mystic artifacts, dazzling celestial realms and battles that shake heaven and earth.', lens: 'VFX Celestial Light' },
    ],
  },
  pipeline: {
    eyebrow: 'Smart transformation pipeline',
    title: 'Paste a story, get a script',
    description:
      'Deep semantic analysis spots dramatic conflict and turns long-winded prose into concise camera directions.',
    step1: 'Step 01 • Source text',
    step1Tag: 'Prose',
    step2: 'Step 02 • Beat analysis',
    step2Footer: 'Ready to render the script',
    step3: 'Step 03 • Shooting script',
    exportLabel: 'Export as:',
    dialogueFilterLabel: 'Redundant dialogue trimmed:',
    dialogueFilterValue: (percent: number) => `${percent}% DONE`,
    source: [
      '"At midnight the city drowned in a damp, heavy storm. Police sirens echoed through the empty alleys. Nhat hurried on, his soaked trench coat clinging to his shoulders."',
      '"He stopped beneath the only streetlight still flickering and, with a trembling hand, pulled a red sealed envelope from his inside pocket. He told himself not to look back, but the footsteps behind him grew faster and faster..."',
    ],
    sourceLength: 'Length: 248 words',
    sourceStatus: '100% loaded',
    analysis: [
      { label: 'Setting', value: 'EXT. - RAINY NIGHT' },
      { label: 'Characters', value: 'NHAT (30s) + STALKER' },
      { label: 'Intensity', value: 'HIGH (LEVEL 4)' },
      { label: 'Key prop', value: 'RED ENVELOPE' },
    ],
    script: {
      slugline: 'SCENE 1. EXT. FLOODED ALLEY - NIGHT',
      blocks: [
        '[CLOSE-UP - TRACKING]',
        "NHAT's leather shoes slam into a puddle, spraying white foam. His breath turns to white mist in the pouring rain.",
        '[MEDIUM SHOT - FROM BEHIND]',
        'The streetlight flickers on and off [SFX: ELECTRIC CRACKLE]. Nhat freezes. His trembling hand clutches the red envelope to his chest.',
      ],
      character: 'NHAT',
      parenthetical: '(panting, spinning toward the darkness)',
      dialogue: '"Who\'s there?! Show yourself!"',
    },
  },
  steps: {
    eyebrow: 'Cut production time',
    title: 'From story to script in 3 steps',
    items: [
      { title: 'Paste your source story', description: 'Enter a chapter link, paste raw text or upload a .docx/.txt file — up to 50,000 words per session.', note: 'Works with any text format' },
      { title: 'AI reviews & extracts events', description: 'The Auteur engine trims rambling inner monologue, rebalances the conflict beats, tags camera angles and estimates the duration of every shot.', note: 'Lens & lighting suggestions' },
      { title: 'Export the script & storyboard', description: 'Download a finished Hollywood-format draft to share right away with your DOP, cast and production team — no reformatting needed.', note: 'Ready to shoot on set' },
    ],
  },
  pricing: {
    eyebrow: 'Flexible pricing • No hidden fees',
    title: 'Choose the plan that fits you',
    description: 'For independent novelists, YouTube/TikTok creators and professional short-film production teams.',
    featuredBadge: 'Most popular • Save 40%',
    notIncluded: 'Not included: ',
    buyNow: 'Buy now',
    checkoutUnavailable: 'Online checkout coming soon',
    paymentNote: 'Pay by VietQR and your account is activated within 30 seconds. E-invoices (VAT) available for businesses.',
    refund: '7-day money-back guarantee',
    dataSecurity: '100% data security',
    plans: {
      free: {
        audience: 'Starter',
        name: 'Free',
        price: '0',
        unit: 'VND / FOREVER',
        description: 'Perfect for trying out scene adaptation on short stories.',
        features: [
          { text: 'Up to 3 scenes / day' },
          { text: '2,000 words per upload' },
          { text: 'Plain-text export' },
          { text: 'No professional FDX export', included: false },
        ],
        cta: 'Start for free',
      },
      basic: {
        audience: 'Film creators',
        name: 'Basic',
        price: '99,000',
        unit: 'VND / MONTH',
        description: 'Built for emerging screenwriters and creator teams releasing short films regularly.',
        features: [
          { strong: 'Unlimited', text: ' script scenes' },
          { text: 'Unlock all ', strong: '18 visual styles' },
          { text: 'Hollywood PDF & Final Draft (.fdx) export' },
          { text: 'Up to 50,000 words / project' },
          { text: 'Lifetime commercial rights' },
        ],
        cta: 'Upgrade to Basic →',
      },
      pro: {
        audience: 'Production house',
        name: 'Professional',
        price: '199,000',
        unit: 'VND / MONTH',
        description: 'The complete production toolkit with character psychology analysis and AI storyboard sketches.',
        features: [
          { text: 'Everything in Basic' },
          { text: 'Automatic AI storyboard frame sketches' },
          { text: 'Camera-angle sheets and DOP equipment lists' },
          { text: 'Dedicated 1-on-1 technical support via Zalo' },
        ],
        cta: 'Get Studio',
      },
    },
  },
  testimonials: {
    eyebrow: 'Loved by the creative community',
    title: 'Trusted by 4,200+ authors & independent filmmakers',
    description: 'Hear from people who turned the pages of a book into their first films with StoryToScene.',
    rating: 'Rated 5 out of 5 stars',
    items: [
      {
        quote:
          '"Pre-production for a 15-minute short used to take me at least three weeks of breaking down every detail. With StoryToScene I just paste in a chapter and instantly get scenes with remarkably accurate camera suggestions. It saves a whole week of work with my DOP!"',
        role: 'Independent director • Short films',
        work: 'The Missing Night',
      },
      {
        quote:
          '"As a web novelist used to long passages of inner monologue, I really struggled to adapt my work into dialogue-driven scripts. The Auteur AI keeps the soul of each character while trimming dialogue sharply and concisely, right on the film\'s rhythm."',
        role: 'Novelist • Webtoon writer',
        work: 'A Summer Promise',
      },
      {
        quote:
          '"What surprised the whole production team was the ability to export industry-standard Final Draft (.fdx) files directly. Lens specs, lighting and scene breakdowns go straight into our shooting workflow without reformatting a single line."',
        role: 'VFX & Production Lead • Saigon Studio',
        work: undefined,
      },
    ],
  },
  faq: {
    eyebrow: 'Got questions?',
    title: 'Frequently asked questions',
    items: [
      {
        question: 'Who owns the copyright to the generated script?',
        answer:
          'You own 100% of the copyright to the script, the scene ideas and the dramatic structure generated by AI. You are free to shoot it, sell it, submit it to film festivals or commercialize it without sharing rights with StoryToScene.',
      },
      {
        question: 'Are scripts compatible with professional screenwriting software?',
        answer:
          'Yes. Scripts are exported in Hollywood format as Final Draft (.fdx), PDF and DOCX, so you can keep working in professional screenwriting tools without reformatting.',
      },
      {
        question: 'Do I need to provide my own OpenAI API key?',
        answer: 'No. All AI processing is built into every plan — there is no need to sign up for or enter your own API key.',
      },
      {
        question: 'How does the AI handle a chapter with lots of characters?',
        answer:
          'During beat analysis, the AI identifies each character and assigns them to the right scenes and lines of dialogue. You can review and adjust the character list before exporting the script.',
      },
    ],
  },
  blog: {
    eyebrow: 'Screenwriting & AI filmmaking academy',
    title: 'Film Corner & Adaptation Tips',
    description: 'Screenwriting tips, story-beat breakdown techniques and the latest ways AI is used in film pre-production.',
    viewAllCount: (total: number) => `Browse all ${total} in-depth articles`,
    viewAll: 'View all articles',
  },
  finalCta: {
    titleLead: 'Ready to bring your words',
    titleAccent: 'to the big screen?',
    description: 'Join 4,200+ authors, directors and filmmakers turning thousands of pages into shooting scripts every week.',
    primary: 'Start adapting for free',
    secondary: 'Explore 8 genre presets',
    ownership: '100% owned by the author',
    speed: 'Processed in under 60 seconds',
  },
  footer: {
    tagline:
      'An advanced AI platform for crafting cinematic scripts. Turn ideas, novels and short stories into Hollywood-standard shooting drafts in moments.',
    socialUnavailable: (label: string) => `${label} page coming soon`,
    copyright: (year: number) => `© ${year} StoryToScene Studio Inc. All rights reserved.`,
    columns: {
      product: 'Product',
      resources: 'Resources',
      legal: 'Legal & Studio',
    },
    links: {
      pipeline: 'How it works',
      genres: 'Story genres',
      pricing: 'Pricing',
      releaseNotes: 'Release v2.4',
      docs: 'Documentation',
      faq: 'FAQ',
      blog: 'Film Corner blog',
      samples: 'Sample scripts',
      community: 'AI Screenwriters Club',
      terms: 'Terms of service',
      privacy: 'Privacy policy',
      copyright: 'Copyright',
      partnership: 'Partnerships',
    },
  },
}
