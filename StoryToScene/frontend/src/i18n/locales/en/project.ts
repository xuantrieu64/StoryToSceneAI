import type { Messages } from '@/i18n'

const plural = (count: number, one: string, many: string) => `${count} ${count === 1 ? one : many}`

export const project: Messages['project'] = {
  overview: 'Overview',
  breadcrumb: 'Breadcrumb',
  myProjects: 'My projects',
  notFoundTitle: 'Project not found',
  notFoundBody: 'The project may have been deleted or the link is incorrect.',
  backToProjects: 'Back to My projects',
  summary: {
    label: 'Project details',
    frame: (ratio: string) => `${ratio} frame`,
    chapters: (count: number) => (count > 0 ? plural(count, 'chapter', 'chapters') : 'No chapters yet'),
    scripts: (count: number) => (count > 0 ? plural(count, 'script', 'scripts') : 'No scripts yet'),
  },
  nextStep: {
    eyebrow: 'Next step',
    allDoneTitle: 'All stages complete',
    allDoneBody: 'You can go back to any stage to make changes.',
    comingSoon: 'Coming soon',
  },
  stagesTitle: 'Stages',
  stagesHint: 'Work through them in order — you can return to any step.',
  stagesDone: (done: number, total: number) => `${done} / ${total} stages done`,
  progressLabel: 'Completion progress',
  progressValue: (done: number, total: number) => `${done} of ${total} stages`,
  stageLabel: (number: number, title: string, status: string) => `Stage ${number}: ${title}, ${status}`,
  comingSoonSuffix: (label: string) => `${label} (coming soon)`,
  comingSoon: 'Coming soon',
  status: {
    notImported: 'Not imported',
    notStarted: 'Not started',
    none: 'None yet',
    chapters: (count: number) => plural(count, 'chapter', 'chapters'),
    scripts: (count: number) => plural(count, 'script', 'scripts'),
    approved: (approved: number, total: number) => `${approved}/${total} approved`,
    episodes: (done: number, total: number) => `${done}/${total} episodes`,
    shots: (done: number, total: number) => `${done}/${total} shots`,
    lines: (done: number, total: number) => `${done}/${total} lines`,
    clips: (done: number, total: number) => `${done}/${total} clips`,
  },
  stages: {
    story: {
      title: 'Story',
      description: 'Paste or upload your story; chapters are split automatically.',
      next: { title: 'Add your story to the project', description: 'Paste or upload your story file. StoryToScene splits it into chapters so you can choose which ones to script.', cta: 'Open Story' },
    },
    scriptAssistant: {
      title: 'Script assistant',
      description: 'Chat to turn chapters into script episodes.',
      next: { title: 'Turn chapters into scripts', description: 'Chat with the assistant to turn story chapters into script episodes.', cta: 'Open Script assistant' },
    },
    script: {
      title: 'Scripts',
      description: 'Review and edit each script episode.',
      next: { title: 'Polish your scripts', description: 'Review and edit each script episode.', cta: 'Open Scripts' },
    },
    characters: {
      title: 'Characters',
      description: 'Generate reference images, approve and lock their look.',
      next: { title: 'Create characters', description: 'Generate reference images, then approve and lock each character’s look.', cta: 'Open Characters' },
    },
    storyboard: {
      title: 'Storyboard',
      description: 'Break each episode into scenes and shots.',
      next: { title: 'Build the storyboard', description: 'Break each episode into scenes and shots.', cta: 'Open Storyboard' },
    },
    frames: {
      title: 'Frames',
      description: 'Generate an image for every shot.',
      next: { title: 'Generate frames', description: 'Generate an image for every shot.', cta: 'Open Frames' },
    },
    voice: {
      title: 'Voice-over',
      description: 'Read the dialogue with AI voices.',
      next: { title: 'Record voice-over', description: 'Read the dialogue with AI voices.', cta: 'Open Voice-over' },
    },
    video: {
      title: 'Video',
      description: 'Turn frames into clips and preview the full episode.',
      next: { title: 'Edit the video', description: 'Turn frames into clips and preview the full episode.', cta: 'Open Video' },
    },
  },
  storyboardSubtitle: {
    noScripts: 'No script episodes yet',
    clips: (ready: number, total: number) => `${ready}/${total} shots have clips`,
    noClips: 'No storyboard to build a video from yet',
    voices: (ready: number, total: number) => `${ready}/${total} lines voiced`,
    noVoices: 'No dialogue to voice yet',
    frames: (ready: number, total: number) => `${ready}/${total} shots have frames`,
    noFrames: 'No storyboard to generate frames from yet',
    boards: (done: number, total: number) => `${done}/${total} episodes have a storyboard`,
  },
  characterNotFound: { title: 'Character not found', body: 'The character may have been deleted or belong to another project.', back: 'Back to characters' },
  scriptNotFound: { title: 'Script episode not found', body: 'The episode may have been deleted or belong to another project.', back: 'Back to scripts' },
}
