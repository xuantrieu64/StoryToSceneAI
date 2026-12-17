/** Trang chủ, header & footer công khai. Thứ tự phần tử mảng khớp với dữ liệu cấu trúc trong home-content.ts. */
export const home = {
  header: {
    homeTop: 'StoryToScene – về đầu trang',
    mainNav: 'Điều hướng chính',
    compactNav: 'Điều hướng (thu gọn)',
    myProjects: 'Dự án của tôi',
    login: 'Đăng nhập',
    tryFree: 'Dùng thử miễn phí',
  },
  nav: {
    pipeline: 'Cách hoạt động',
    genres: 'Thể loại',
    pricing: 'Bảng giá',
    faq: 'FAQ',
    tutorials: 'Hướng dẫn',
    blog: 'Blog',
  },
  ticker: {
    titleLine1: 'Phân cảnh đã khởi tạo',
    titleLine2: 'hôm nay:',
    scenes: [
      { genre: 'Cổ trang', title: 'Vương Triều Máu', stats: '14 phân cảnh • 4k chữ' },
      { genre: 'Trinh thám', title: 'Đêm Mất Tích', stats: '9 phân cảnh • 3k chữ' },
      { genre: 'Ngôn tình', title: 'Hẹn Ước Mùa Hạ', stats: '12 phân cảnh • 5k chữ' },
    ],
  },
  hero: {
    badge: '12 thể loại • 18 phong cách hình ảnh Auteur',
    titleLead: 'Biến truyện thành',
    titleAccent: 'kịch bản phim ngắn',
    description:
      'Dán một chương truyện, AI tự động phân tích bối cảnh, bóc tách chuỗi sự kiện then chốt và tạo ra kịch bản phân cảnh chuẩn Hollywood cho đạo diễn, biên kịch và đoàn làm phim độc lập.',
    primaryCta: 'Đăng ký dùng thử miễn phí',
    secondaryCta: 'Xem kịch bản mẫu',
    trust: ['Không cần thẻ tín dụng', 'Miễn phí 3 chương đầu', 'Chuẩn Final Draft (.FDX)'],
  },
  terminal: {
    figureLabel: 'Minh họa Studio: AI phân tích một cảnh quay và viết kịch bản',
    dramaRatioLabel: 'Tỷ lệ kịch tính (Drama ratio)',
    dramaRatioMeter: 'Tỷ lệ kịch tính',
    shot: 'SHOT 04.B - MEDIUM CLOSE-UP',
    shotNote: 'Ánh sáng neon ướt mưa • Dutch Angle',
    match: '92% Match',
    pace: 'Tiết tấu: Gấp rút',
    conflict: 'Xung đột: Cấp 4 (Cao trào)',
    scene: 'CẢNH 01: NỘI. VĂN PHÒNG ĐIỀU TRA - ĐÊM',
    action:
      'Mưa quất rát mặt kính cửa sổ tầng 4. Khói thuốc lá cuộn từng vệt xanh lam quanh chiếc đèn bàn vàng ố. MINH (45 tuổi, dáng vẻ kiệt quệ) dí sát chiếc kính lúp vào tấm ảnh chụp hiện trường.',
    character: 'MINH',
    parenthetical: '(thì thầm, mắt không rời vết máu)',
    dialogue: '"Kẻ ra tay... không phải là người của thế giới này."',
    extract: 'Trích xuất: 14 Cận cảnh, 6 Góc nghiêng',
  },
  genres: {
    eyebrow: 'Studio presets • 08 thể loại cốt lõi',
    title: 'Không gian cho mọi cốt truyện điện ảnh',
    description:
      'Chọn phong cách thị giác và định hướng kể chuyện đặc thù. Studio tự động tinh chỉnh góc máy, ánh sáng và thoại phù hợp từng thể loại.',
    items: [
      { tag: 'Thôn quê hóm hỉnh', title: 'Hài hước đời sống', description: 'Tiết tấu nhanh, thoại hóm hỉnh, bắt trọn từng khoảnh khắc bình dị rộn rã tiếng cười.', lens: '18 phong cách lens' },
      { tag: 'Học đường nhật ký', title: 'Thanh xuân hoài niệm', description: 'Trong trẻo, góc quay đón nắng dịu mát, lột tả trọn vẹn xúc cảm rung động đầu đời.', lens: 'Tone pastel dịu' },
      { tag: 'Tình cảm gia đình', title: 'Gia đình ấm áp', description: 'Tình cảm dung dị qua mâm cơm gia đình, nhịp cắt tĩnh lặng giàu chiều sâu rung cảm.', lens: 'Ánh sáng vàng ấm' },
      { tag: 'Sử thi cung đình', title: 'Sử thi hào hùng', description: 'Trang phục hoàng triều lộng lẫy, bối cảnh đại diện uy nghiêm với củ máy đại cảnh.', lens: 'Toàn cảnh Anamorphic' },
      { tag: 'Dân gian rùng rợn', title: 'Kinh dị tâm linh', description: 'Huyền bí dân gian, bóng tối u ám bủa vây, nhịp thở ngắt quãng và âm vang rợn người.', lens: 'Low-Key Chiaroscuro' },
      { tag: 'Kiếm vũ đêm mưa', title: 'Hành động nhiệt huyết', description: 'Chuyển động dồn dập, tia lửa và chạm tóe sáng, củ máy lia góc nghiêng nghẹt thở.', lens: 'Shaky-Cam Dynamic' },
      { tag: 'Neo-noir mystery', title: 'Trinh thám ly kỳ', description: 'Manh mối mập mờ, ánh đèn ven rèm chớp tắt, những cú twist bẻ lái không thể đoán trước.', lens: 'Noir Shadow & Slits' },
      { tag: 'Huyền huyễn vũ trụ', title: 'Tiên hiệp kỳ ảo', description: 'Pháp bảo huyền diệu, tiên cảnh bồng lai rực rỡ và những đại chiến rung chuyển đất trời.', lens: 'VFX Celestial Light' },
    ],
  },
  pipeline: {
    eyebrow: 'Quy trình biến đổi thông minh',
    title: 'Dán truyện vào, nhận lại kịch bản',
    description:
      'Hệ thống phân tách ngữ nghĩa sâu sắc: nhận diện xung đột kịch bản, chuyển hóa đoạn văn miêu tả rườm rà thành chỉ dẫn máy quay súc tích.',
    step1: 'Bước 01 • Văn bản gốc',
    step1Tag: 'Truyện chữ',
    step2: 'Bước 02 • Phân tích nhịp',
    step2Footer: 'Sẵn sàng render kịch bản',
    step3: 'Bước 03 • Kịch bản phân cảnh',
    exportLabel: 'Xuất định dạng:',
    dialogueFilterLabel: 'Rà lọc thoại thừa:',
    dialogueFilterValue: (percent: number) => `ĐẠT ${percent}%`,
    source: [
      '"Thành phố lúc nửa đêm chìm trong cơn giông âm ướt. Tiếng còi xe cảnh sát từ xa vọng lại qua các hẻm vắng. Nhật bước chân vội vã, chiếc áo măng tô sũng nước bám chặt lấy vai anh."',
      '"Anh dừng lại dưới bóng cột đèn cao áp duy nhất còn nhấp nháy, bàn tay run rẩy rút chiếc phong bì niêm phong đỏ từ túi trong. Anh tự nhủ không được quay đầu lại, nhưng tiếng bước chân phía sau ngày một dồn dập..."',
    ],
    sourceLength: 'Độ dài: 248 từ',
    sourceStatus: '100% đã nạp',
    analysis: [
      { label: 'Bối cảnh', value: 'NGOẠI - ĐÊM MƯA' },
      { label: 'Nhân vật', value: 'NHẬT (30s) + KẺ BÁM ĐUÔI' },
      { label: 'Cường độ', value: 'CAO ĐỘ (BẬC 4)' },
      { label: 'Đạo cụ chính', value: 'PHONG BÌ ĐỎ' },
    ],
    script: {
      slugline: 'CẢNH 1. NGOẠI. CON HẺM ƯỚT SŨNG - ĐÊM',
      blocks: [
        '[GÓC MÁY CẬN CẢNH (CLOSE-UP) - THEO CHÂN]',
        'Đôi giày da của NHẬT nện mạnh lên vũng nước đọng, bắn bọt trắng xóa. Hơi thở phả ra thành luồng khói trắng dưới làn mưa xối xả.',
        '[GÓC MÁY TRUNG CẢNH - TỪ PHÍA SAU]',
        'Đèn đường chập tắt liên hồi [SFX: TIẾNG TẠCH ĐIỆN]. Nhật đột ngột khựng lại. Tay run rẩy ghì chặt chiếc phong bì đỏ trước lồng ngực.',
      ],
      character: 'NHẬT',
      parenthetical: '(thở dốc, quay phắt lại vào bóng tối)',
      dialogue: '"Ai đó?! Xuất đầu lộ diện đi!"',
    },
  },
  steps: {
    eyebrow: 'Tối ưu hóa thời gian sản xuất',
    title: 'Từ truyện đến kịch bản trong 3 bước',
    items: [
      { title: 'Dán văn bản truyện gốc', description: 'Nhập trực tiếp đường link chương truyện, dán văn bản thô hoặc tải lên tập tin docx/txt với dung lượng xử lý lên tới 50.000 từ mỗi phiên làm việc.', note: 'Hỗ trợ mọi định dạng chữ' },
      { title: 'AI rà soát & trích sự kiện', description: 'Thuật toán Auteur lọc bỏ những đoạn miêu tả nội tâm lan man, phân bổ lại nhịp xung đột, gán thẻ góc máy và xác định thời lượng dự kiến cho từng cảnh quay.', note: 'Gợi ý ống kính & ánh sáng' },
      { title: 'Xuất kịch bản & phân cảnh', description: 'Tải về bản thảo chuẩn Hollywood hoàn thiện để gửi ngay cho đạo diễn hình ảnh (DOP), diễn viên và ban chủ nhiệm sản xuất mà không cần chỉnh sửa lại font chữ.', note: 'Sẵn sàng quay ngay trên phim trường' },
    ],
  },
  pricing: {
    eyebrow: 'Chi phí linh hoạt • Không phí ẩn',
    title: 'Chọn gói phù hợp với bạn',
    description:
      'Dành cho tác giả tiểu thuyết độc lập, nhà sáng tạo nội dung YouTube/TikTok và các đội ngũ sản xuất phim ngắn chuyên nghiệp.',
    featuredBadge: 'Phổ biến nhất • Tiết kiệm 40%',
    notIncluded: 'Không bao gồm: ',
    checkoutUnavailable: 'Thanh toán trực tuyến sắp ra mắt',
    buyNow: 'Mua ngay',
    paymentNote: 'Thanh toán quét mã VietQR tự động kích hoạt tài khoản trong 30 giây. Hỗ trợ doanh nghiệp xuất hóa đơn VAT điện tử.',
    refund: 'Cam kết hoàn tiền trong 7 ngày',
    dataSecurity: 'Bảo mật dữ liệu 100%',
    plans: {
      free: {
        audience: 'Gói khám phá',
        name: 'Miễn Phí',
        price: '0',
        unit: 'VND / MÃI MÃI',
        description: 'Hoàn hảo để trải nghiệm năng lực chuyển thể phân cảnh từ các mẩu truyện ngắn.',
        features: [
          { text: 'Tối đa 3 phân cảnh / ngày' },
          { text: 'Dung lượng 2.000 từ / lần nạp' },
          { text: 'Xuất văn bản thô dạng Text' },
          { text: 'Không hỗ trợ xuất file FDX chuyên dụng', included: false },
        ] as { text: string; strong?: string; included?: boolean }[],
        cta: 'Bắt đầu miễn phí',
      },
      basic: {
        audience: 'Nhà sáng tạo phim',
        name: 'Gói Cơ Bản',
        price: '99.000',
        unit: 'VND / THÁNG',
        description: 'Dành riêng cho biên kịch trẻ và nhóm sáng tạo nội dung ra mắt phim ngắn định kỳ.',
        features: [
          { strong: 'Không giới hạn', text: ' phân cảnh kịch bản' },
          { text: 'Mở khóa toàn bộ ', strong: '18 phong cách hình ảnh' },
          { text: 'Xuất file PDF Hollywood & Final Draft (.fdx)' },
          { text: 'Giới hạn 50.000 từ / dự án' },
          { text: 'Quyền thương mại tác phẩm trọn đời' },
        ] as { text: string; strong?: string; included?: boolean }[],
        cta: 'Nâng cấp gói Cơ bản →',
      },
      pro: {
        audience: 'Production house',
        name: 'Chuyên Nghiệp',
        price: '199.000',
        unit: 'VND / THÁNG',
        description: 'Đầy đủ bộ công cụ sản xuất, phân tích tâm lý nhân vật và phác họa storyboard AI.',
        features: [
          { text: 'Toàn bộ tính năng của Gói Cơ Bản' },
          { text: 'Tự động phác họa Storyboard AI khung hình' },
          { text: 'Xuất bảng gợi ý góc máy và danh mục thiết bị DOP' },
          { text: 'Hỗ trợ kỹ thuật 1-1 chuyên sâu qua Zalo' },
        ] as { text: string; strong?: string; included?: boolean }[],
        cta: 'Đăng ký Studio',
      },
    },
  },
  testimonials: {
    eyebrow: 'Đánh giá từ cộng đồng sáng tạo',
    title: 'Được tin dùng bởi hơn 4.200+ tác giả & nhà làm phim độc lập',
    description: 'Lắng nghe chia sẻ từ những người đã biến trang sách thành những thước phim điện ảnh đầu tay cùng StoryToScene.',
    rating: 'Đánh giá 5 trên 5 sao',
    items: [
      {
        quote:
          '"Trước đây tiền kỳ một kịch bản phim ngắn 15 phút tốn của tôi ít nhất 3 tuần bóc tách từng chi tiết. Với StoryToScene, tôi chỉ cần dán chương truyện vào là có ngay phân cảnh với góc máy gợi ý chính xác đến kinh ngạc. Tiết kiệm cả tuần làm việc với DOP!"',
        role: 'Đạo diễn độc lập • Phim ngắn',
        work: 'Đêm Mất Tích',
      },
      {
        quote:
          '"Viết tiểu thuyết mạng quen lối miêu tả nội tâm dài dòng, tôi từng rất chật vật khi chuyển thể sang kịch bản thoại. Thuật toán Auteur AI giữ được trọn vẹn hồn cốt của nhân vật nhưng lọc thoại cực kỳ sắc bén, súc tích chuẩn nhịp phim."',
        role: 'Tác giả tiểu thuyết • Webtoon',
        work: 'Hẹn Ước Mùa Hạ',
      },
      {
        quote:
          '"Điều khiến cả team sản xuất bất ngờ là khả năng xuất trực tiếp file Final Draft (.fdx) chuẩn công nghiệp. Các thông số lens, ánh sáng và phân cảnh được nạp thẳng vào workflow quay mà không phải format lại dòng nào."',
        role: 'Trưởng nhóm VFX & Sản xuất • Sài Gòn Studio',
        work: undefined as string | undefined,
      },
    ],
  },
  faq: {
    eyebrow: 'Giải đáp thắc mắc',
    title: 'Câu hỏi thường gặp',
    items: [
      {
        question: 'Bản quyền của kịch bản sau khi tạo ra sẽ thuộc về ai?',
        answer:
          '100% bản quyền kịch bản, các ý tưởng phân cảnh và cấu trúc kịch tính do AI tạo ra đều thuộc sở hữu hoàn toàn của bạn. Bạn có toàn quyền sử dụng để bấm máy, bán kịch bản, tham dự liên hoan phim hoặc thương mại hóa mà không phải chia sẻ bản quyền với StoryToScene.',
      },
      {
        question: 'Kịch bản có tương thích với các phần mềm viết kịch bản chuyên dụng không?',
        answer:
          'Có. Kịch bản được xuất theo chuẩn Hollywood ở định dạng Final Draft (.fdx), PDF và DOCX, nên có thể mở tiếp trong các phần mềm viết kịch bản chuyên dụng mà không phải định dạng lại.',
      },
      {
        question: 'Tôi có cần phải tự cung cấp OpenAI API Key riêng không?',
        answer: 'Không. Toàn bộ xử lý AI đã được tích hợp sẵn trong từng gói dịch vụ, bạn không cần đăng ký hay nhập API key riêng.',
      },
      {
        question: 'Nếu một chương truyện có quá nhiều nhân vật thì AI xử lý ra sao?',
        answer:
          'Ở bước phân tích nhịp, AI nhận diện từng nhân vật và gán họ vào đúng cảnh, lời thoại tương ứng. Bạn có thể xem và chỉnh lại danh sách nhân vật trước khi xuất kịch bản.',
      },
    ],
  },
  blog: {
    eyebrow: 'Học viện biên kịch & điện ảnh AI',
    title: 'Góc điện ảnh & Kinh nghiệm chuyển thể',
    description: 'Cập nhật mẹo viết kịch bản, kỹ thuật phân rã nhịp truyện và xu hướng ứng dụng AI trong quy trình tiền kỳ sản xuất phim.',
    viewAllCount: (total: number) => `Xem toàn bộ ${total} bài viết chuyên sâu`,
    viewAll: 'Xem tất cả bài viết',
  },
  finalCta: {
    titleLead: 'Sẵn sàng đưa con chữ của bạn',
    titleAccent: 'lên màn ảnh lớn?',
    description: 'Tham gia cùng hơn 4.200 tác giả, đạo diễn và nhà làm phim đang biến hàng nghìn trang truyện thành kịch bản phân cảnh mỗi tuần.',
    primary: 'Bắt đầu chuyển thể miễn phí',
    secondary: 'Xem 8 preset thể loại',
    ownership: 'Bảo đảm 100% thuộc tác giả',
    speed: 'Tốc độ xử lý dưới 60 giây',
  },
  footer: {
    tagline:
      'Nền tảng kiến tạo kịch bản điện ảnh tiên tiến bằng trí tuệ nhân tạo. Chuyển hóa ý tưởng, tiểu thuyết và truyện ngắn thành bản thảo phân cảnh tiêu chuẩn Hollywood trong tích tắc.',
    socialUnavailable: (label: string) => `Trang ${label} sắp được cập nhật`,
    copyright: (year: number) => `© ${year} StoryToScene Studio Inc. Toàn bộ bản quyền được bảo lưu.`,
    columns: {
      product: 'Sản phẩm',
      resources: 'Tài nguyên',
      legal: 'Pháp lý & Studio',
    },
    links: {
      pipeline: 'Cách hoạt động',
      genres: 'Thể loại truyện',
      pricing: 'Bảng giá',
      releaseNotes: 'Bản phát hành v2.4',
      docs: 'Tài liệu hướng dẫn',
      faq: 'Câu hỏi thường gặp',
      blog: 'Blog Góc điện ảnh',
      samples: 'Kho kịch bản mẫu',
      community: 'Hội biên kịch AI',
      terms: 'Điều khoản dịch vụ',
      privacy: 'Chính sách bảo mật',
      copyright: 'Bản quyền tác phẩm',
      partnership: 'Liên hệ hợp tác',
    },
  },
}
