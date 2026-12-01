Khán giả có thể quên cốt truyện, nhưng hiếm khi quên một **nhân vật điện ảnh** được xây dựng tốt. Với sự hỗ trợ của AI, giờ đây bạn có thể phác thảo hồ sơ nhân vật, tạo ảnh mẫu ngoại hình và giữ nhân vật đồng nhất qua hàng trăm khung hình chỉ trong một buổi làm việc. Nhưng AI chỉ phát huy tác dụng khi bạn biết đặt đúng câu hỏi.

Bài viết này hướng dẫn quy trình bốn bước để xây dựng nhân vật bằng AI mà vẫn giữ được chiều sâu và cá tính.

## Nhân vật điện ảnh khác nhân vật tiểu thuyết ở đâu

Trong tiểu thuyết, người đọc hiểu nhân vật qua suy nghĩ được kể lại. Trên màn hình, khán giả chỉ hiểu nhân vật qua ba kênh:

- **Ngoại hình:** khuôn mặt, dáng người, trang phục, đạo cụ đi kèm.
- **Hành động:** họ làm gì khi gặp áp lực.
- **Lời nói:** cách họ nói, và cả những điều họ không nói.

Vì vậy, hồ sơ nhân vật điện ảnh cần cụ thể đến mức một họa sĩ hoặc một mô hình AI có thể *vẽ* ra được, và một diễn viên có thể *diễn* ra được.

## Bước 1: Xác định "mong muốn" và "nhu cầu"

Mọi nhân vật chính đáng nhớ đều có hai lớp động cơ:

1. **Mong muốn (want):** điều nhân vật chủ động theo đuổi trong phim – lấy lại cuốn sổ, thắng cuộc thi, tìm người mẹ thất lạc.
2. **Nhu cầu (need):** điều nhân vật thật sự cần để trưởng thành, thường chính họ không nhận ra – học cách tha thứ, chấp nhận thất bại, dám tin người khác.

Xung đột giữa hai lớp này tạo nên chiều sâu. Khi làm việc với AI, hãy cung cấp cả hai thay vì chỉ mô tả tính cách chung chung như "dũng cảm, thông minh".

### Mẫu yêu cầu gợi ý

```text
Nhân vật: Mai, 28 tuổi, phóng viên điều tra.
Mong muốn: tìm cuốn sổ ghi chép cha để lại trước khi bị tiêu hủy.
Nhu cầu: chấp nhận rằng cô đã sai khi cắt đứt liên lạc với cha.
Hãy đề xuất 5 hành động nhỏ trong một đêm thể hiện được mâu thuẫn này
mà không dùng lời thoại giải thích.
```

## Bước 2: Mô tả ngoại hình có thể "khóa" được

Một trong những vấn đề lớn nhất khi tạo hình ảnh bằng AI là nhân vật **thay đổi khuôn mặt** giữa các cảnh. Để hạn chế, mô tả ngoại hình cần:

- **Cụ thể và đo đếm được:** "tóc đen dài ngang vai, buộc thấp, mái lệch phải" tốt hơn "tóc đẹp".
- **Có đặc điểm nhận dạng:** một vết sẹo nhỏ trên chân mày, chiếc đồng hồ cũ của cha, áo khoác kaki bạc màu.
- **Tách phần cố định và phần thay đổi:** khuôn mặt, vóc dáng là cố định; trang phục có thể thay theo cảnh nhưng nên có một đạo cụ "chữ ký" xuyên suốt.

![Nhóm nhân vật học sinh với trang phục và tạo hình nhất quán](/storage/blog/seed/genre-thanh-xuan.webp "Đặc điểm nhận dạng rõ ràng giúp nhân vật đồng nhất qua nhiều cảnh")

### Duyệt và khóa ảnh mẫu

Sau khi tạo nhiều phiên bản ảnh mẫu, hãy chọn **một phiên bản chuẩn** và khóa lại làm tham chiếu cho mọi khung hình sau. Trong StoryToScene, bước "Nhân vật" cho phép duyệt và khóa ngoại hình trước khi chuyển sang tạo khung hình, nhờ vậy các cảnh không bị lệch mặt.

## Bước 3: Xây dựng giọng nói riêng

Nhân vật có cá tính khi bạn che tên đi mà vẫn nhận ra ai đang nói. Hãy xác định cho mỗi nhân vật:

| Yếu tố | Ví dụ với nhân vật Mai | Ví dụ với nhân vật Bác Tư |
| --- | --- | --- |
| Nhịp câu | Ngắn, dồn dập, hay hỏi | Chậm, nhiều khoảng lặng |
| Từ vựng | Thuật ngữ báo chí, thẳng thắn | Cách nói cũ, ẩn dụ |
| Điều tránh nói | Không bao giờ nhắc tới cha | Không trả lời thẳng câu hỏi |
| Thói quen | Ghi chép mọi thứ vào điện thoại | Lau kính khi suy nghĩ |

Bạn có thể yêu cầu AI viết lại cùng một đoạn thoại theo giọng của từng nhân vật để kiểm tra mức độ khác biệt.

## Bước 4: Thiết kế hành trình thay đổi

Ngay cả trong phim ngắn 10 phút, nhân vật chính cần có sự thay đổi – dù nhỏ. Hãy phác thảo ba điểm:

1. **Điểm bắt đầu:** nhân vật đang tin vào điều gì sai?
2. **Khoảnh khắc thử thách:** sự kiện nào buộc họ phải đối mặt với niềm tin đó?
3. **Điểm kết thúc:** họ chọn gì? Lựa chọn đó cho thấy họ đã khác đi thế nào?

Sự thay đổi này phải được thể hiện bằng **một hành động cụ thể** ở cuối phim. Ví dụ: Mai cuối cùng bấm gọi vào số điện thoại cũ của cha – dù biết sẽ không ai bắt máy.

## Những sai lầm thường gặp khi dùng AI xây dựng nhân vật

- **Chấp nhận bản nháp đầu tiên.** AI có xu hướng đưa ra nhân vật "an toàn" và quen thuộc. Hãy yêu cầu thêm phương án và kết hợp chi tiết đắt giá từ nhiều phiên bản.
- **Mô tả tính cách bằng tính từ.** "Tốt bụng, thông minh" không cho AI và diễn viên điều gì để làm. Thay bằng hành động.
- **Quên nhân vật phản diện.** Phản diện cần động cơ thuyết phục không kém nhân vật chính.
- **Không khóa ngoại hình.** Bỏ qua bước duyệt ảnh mẫu khiến bạn mất rất nhiều thời gian sửa khung hình về sau.

## Kết hợp nhân vật với phong cách hình ảnh

Thiết kế nhân vật cần phù hợp với phong cách tổng thể của phim. Một nhân vật trong phong cách anime thập niên 90 sẽ có tỷ lệ, đường nét và bảng màu khác hẳn nhân vật trong phim đô thị chân thực. Tham khảo bài 18 phong cách hình ảnh Auteur để chọn phong cách trước, rồi mới mô tả chi tiết ngoại hình.

**Tóm lại:** AI giúp bạn đi nhanh từ ý tưởng đến hình ảnh, nhưng chiều sâu của nhân vật vẫn đến từ những câu hỏi đúng: họ muốn gì, họ cần gì, họ nói và hành động khác người khác ra sao, và họ thay đổi thế nào khi câu chuyện kết thúc.
