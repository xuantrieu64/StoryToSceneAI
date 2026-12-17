import type { ProjectSettingKey } from '../types/project'

/** 8 ô bối cảnh dự án. Nhãn & gợi ý nằm ở bản dịch `dashboard.settingFields.<key>`. */
export const settingFields: { key: ProjectSettingKey }[] = [
  { key: 'era' },
  { key: 'location' },
  { key: 'people' },
  { key: 'costume' },
  { key: 'architecture' },
  { key: 'signage' },
  { key: 'dailyLife' },
  { key: 'forbidden' },
]
