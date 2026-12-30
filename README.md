# DCENOVA Coupons – WordPress plugin

Plugin chạy trên https://dcenova.com (cửa hàng, coupon, deal, link /go/).
Kho này chỉ dùng để **phát hành**: WordPress đọc `update.json` và hiện nút **Update now** trong Plugins.

| Thư mục / file | Dùng để làm gì |
|---|---|
| `update.json` | Phiên bản mới nhất, link tải ZIP, mã sha256 (plugin 2.14.0 trở lên kiểm tra mã này trước khi cài) |
| `releases/` | File ZIP từng phiên bản |
| `dcenova-coupons/` | Mã nguồn của phiên bản mới nhất (đúng nội dung file ZIP) |

**Update link** (dán vào WordPress → Stores → Google Sheet Sync → ô update link):

```
https://raw.githubusercontent.com/bonglinh439-coder/DCENOVA-Coupons-Plugin/main/update.json
```

## Quy tắc phát hành
1. Chỉ đưa phiên bản lên `update.json` **sau khi chủ web duyệt**.
2. Tắt cập nhật tự động của plugin trong WordPress (Plugins → Disable auto-updates): web chỉ cập nhật khi chủ web bấm **Update now**.
3. Mỗi lần phát hành: ZIP mới vào `releases/`, cập nhật `dcenova-coupons/`, cập nhật `update.json` (version, package, sha256, notes).
4. Toàn bộ bối cảnh (bàn giao, nhật ký, kiểm thử, diff) được lưu ở kho riêng của chủ web, không ở đây.

## Phiên bản
| Phiên bản | Ngày | Ghi chú |
|---|---|---|
| 2.25.1 | 30/12/2026 | Sửa 2 lỗi hiển thị: số to trên thẻ ưu đãi giữ đúng loại tiền ("C$15" thay vì "$15"; bảng và euro cũng hiện); dòng "Ships to" không còn bỏ sót Mỹ hoặc Canada khi hãng chỉ không giao một vùng (Hawaii, Yukon...). Phần đo giữ nguyên |
| 2.25.0 | 29/12/2026 | Trang mở nhanh hơn trên điện thoại, hình thức giữ nguyên: thanh cookie hiện sớm hơn, phông chữ và ảnh nhẹ hơn (ảnh gốc giữ nguyên). Sửa logo Hume Health bị cắt ở khung Deal of the day. Phần đo và lựa chọn cookie giữ nguyên |
| 2.24.3 | 29/12/2026 | Đầu trang hãng ghi rõ DCENOVA là web mã giảm giá độc lập, không phải cửa hàng của hãng, và có thể nhận hoa hồng. "Official partner code / offer" thành "Coupon code / Offer". Bỏ câu "We test every code". Chân trang chỉ ghi DCENOVA. "Sea-Gull Watch Official" hiện là "Sea-Gull Watch" (link và tên trong Sheet giữ nguyên). Phần đo giữ nguyên |
| 2.24.2 | 28/12/2026 | Trên điện thoại, bảng xin phép cookie thấp lại (khoảng 1/4 màn hình, trước hơn nửa), không còn che nút sang hãng. Chỉ đổi kiểu hiển thị; câu chữ, nút chọn, cách ghi lựa chọn và phần đo giữ nguyên |
| 2.24.1 | 28/12/2026 | Sửa lỗi của 2.24.0: trên điện thoại, chép mã xong khung mã bị ép dẹp, không đọc được mã. Chỉ đổi kiểu hiển thị |
| 2.24.0 | 28/12/2026 | Sau khi khách chép mã, nút "Go to <Hãng>" nằm ngay dưới mã và to hơn; khách vẫn tự bấm, web không tự mở web hãng. Tiêu đề trang hãng bỏ đuôi "DCENOVA", gọn trong 60 ký tự khi tên hãng cho phép. Sửa lỗi: "1 coupons & deals", ngày tiếng Việt ở 4 trang chính sách, ưu đãi có chữ "New Year Sale" bị ẩn sau dịp lễ dù vẫn còn chạy, tải lại logo bị lỗi (NIKOLATOY). Phần đo giữ nguyên |
| 2.23.2 | 24/12/2026 | Sửa lỗi: mức giảm chỉ cho món thứ hai (GuruNanda 80%, Jesus Canvas 20%) không còn được ghi thành mức giảm tốt nhất của hãng. Khung tóm tắt cột bên chỉ tính ưu đãi đang dùng được, bỏ mã thử giỏ hỏng (Setpower 12%). Thẻ ưu đãi, thứ tự, nút, mã, link, phần đo giữ nguyên |
| 2.23.1 | 24/12/2026 | Sửa lỗi: mô tả trên Google và câu hỏi đáp "ưu đãi tốt nhất" của trang hãng ghi cùng mức giảm với tiêu đề (trước: mô tả lấy ưu đãi mới thêm nhất, hỏi đáp lấy thẻ đầu tiên). Không nêu ưu đãi thử giỏ hỏng, không in mã ra hai chỗ này. Tiêu đề, thứ tự mã, nút bấm, phần đo không đổi |
| 2.23.0 | 15/12/2026 | Tên trang hãng theo việc trang có mã gõ được hay không: có mã riêng của chủ web hoặc mã thử giỏ đạt trong 7 ngày → "<Hãng> Coupons & Promo Codes"; còn lại → "<Hãng> Coupons & Deals". Chỉ về "Deals" khi mã hết hạn, bị gỡ hoặc thử giỏ hỏng 2 lần liền; mọi lần đổi được ghi lại. Không đổi phần đo, seo.php, sitemap |
| 2.22.0 | 15/12/2026 | Hãng không có mã không còn thẻ "<Hãng> Promo Code" (129 hãng, vd ULANZI): dòng Sheet trống cả MÃ COUPON và MÃ DISCOUNT hiện "Shop <Hãng> Deals", điều kiện không nhắc "code"; mỗi lần đọc Sheet / MÃ CLAUDE TÌM và ngay sau khi cập nhật, thẻ nào không có mã mà tên ghi "Code" đều được sửa. Không đổi tên trang, phần đo (GTM/GA4), SEO |
| 2.21.2 | 15/12/2026 | Sửa lỗi: thêm hoặc sửa đoạn tiếng nước khác giờ xoá bộ nhớ trang LiteSpeed như khi đổi mã, nên khách thấy ngay (Tenko 15/12 phải xoá tay). Không đổi phần đo, SEO |
| 2.21.1 | 15/12/2026 | Nút "Save & sync now" đọc luôn tab MẸO MUA và ĐOẠN NGÔN NGỮ KHÁC, nên đoạn mới hiện ngay. Trang Google Sheet Sync ghi lần đọc tab ĐOẠN NGÔN NGỮ KHÁC. Không đổi trang, phần đo, SEO |
| 2.21.0 | 15/12/2026 | Trang hãng có thể hiện thêm một đoạn ngắn bằng tiếng nước khác ngay dưới tên hãng, lấy từ tab ĐOẠN NGÔN NGỮ KHÁC trong Sheet. Dùng đầu tiên: đoạn tiếng Đức cho WHIPL (quảng cáo tiếng Đức). Không đổi phần đo, thẻ SEO, sitemap |
| 2.20.1 | 15/12/2026 | Sửa lỗi: mã có dấu % (EZARC Tools: SOPHIAANDERSON15%) mỗi giờ bị thêm 1 dấu % vào dòng chữ trên thẻ ("Use the code%%%%%..."). Web đọc đủ mã, lần đồng bộ sau tự sửa lại chữ. Không đổi phần đo |
| 2.20.0 | 15/12/2026 | Hãng có cả MÃ COUPON và MÃ DISCOUNT: web hiện cả 2 mã, mỗi mã một thẻ riêng (mức giảm, nhãn thử giỏ riêng). Hãng chỉ có 1 mã: không đổi. Không đổi phần đo |
| 2.19.1 | 15/12/2026 | Sửa lỗi: Sheet đổi tên cột OFFER thành OFFER COUPON và thêm MÃ DISCOUNT + OFFER DISCOUNT – web đọc lại được, 4 hãng có mã chuyển sang MÃ DISCOUNT vẫn giữ mã và mức giảm. Không đổi phần đo |
| 2.19.0 | 14/12/2026 | Sheet đổi (xoá dòng, xoá/đổi mã, đổi link ref, offer, giảm giá khác) thì web chờ chủ web xác nhận ở tab XÁC NHẬN THAY ĐỔI (hoặc ô CHECK, hoặc nút trên trang Google Sheet Sync) rồi mới đổi; dự án mới vẫn lên ngay. Không đổi phần đo |
| 2.18.0 | 14/12/2026 | Nối form đăng ký email với Kit: chủ web dán khoá API ở Stores → Subscribers, người đăng ký tự sang Kit, huỷ trên web thì huỷ cả bên Kit. Không đổi phần đo |
| 2.17.0 | 14/12/2026 | Trang nhóm hàng (/category/…/) thành cẩm nang mua: ưu đãi đã thử giỏ 7 ngày lên đầu, mẹo mua của các hãng trong nhóm (tab MẸO MUA), bài Guides có hãng trong nhóm, nút nhảy nhanh, câu hỏi FAQ "mã nào đã thử". Không đổi phần đo |
| 2.16.5 | 14/12/2026 | Sửa lỗi: cập nhật plugin hoặc đồng bộ đổi mã / kết quả thử giỏ thì xoá bộ nhớ trang LiteSpeed ngay trong lần đó, khách thấy trang mới không cần xoá tay. Không đổi phần đo |
| 2.16.4 | 14/12/2026 | Mức giảm tốt nhất của hãng (tiêu đề "Up to X% off") tính cả deal "Up to X%" khi deal đó thử giỏ ✅ trong 7 ngày. Không đổi phần đo |
| 2.16.3 | 14/12/2026 | Trang Google Sheet Sync hiện lần đọc tab KIỂM ĐỊNH MÃ RIÊNG (số dòng, khớp, cập nhật, mã không khớp); kết quả thử giỏ mới / CÁCH NHẬN đổi thì xoá bộ nhớ trang LiteSpeed. Không đổi phần đo |
| 2.16.2 | 14/12/2026 | Sửa lỗi: tab KIỂM ĐỊNH MÃ RIÊNG được đọc khi bấm Save & sync now và mỗi giờ (2.16.0/2.16.1 chỉ đọc 2 lần/ngày nên mã riêng chưa có nhãn / nút mới ngay). Không đổi phần đo |
| 2.16.1 | 14/12/2026 | Nút theo cơ chế nhận ưu đãi (cột CÁCH NHẬN): chỉ mã nhập tay mới có nút lấy mã; mã tự áp qua link → "Activate Offer", qua popup/Claim → "Get Discount", hãng tự giảm → "Get Deal", kèm 1 dòng hướng dẫn. Gồm cả 2.16.0. Không đổi phần đo |
| 2.16.0 | 14/12/2026 | Sổ kiểm định: nhãn xanh đổi thành "Cart-tested", chỉ hiện khi mã đã chạy trong giỏ thật trong 7 ngày; mã thử giỏ không áp thì ghi rõ dưới ưu đãi và không tính vào "Up to X% off"; tiêu đề trang hãng có "Promo Codes"; H1 rõ hơn cho trang Stores, Coupons, Deals; trang How We Verify Deals nói về thử giỏ. Không đổi phần đo |
| 2.15.9 | 14/12/2026 | Sửa lỗi bài viết kẹt ở nháp: bài Claude đã duyệt (cột ĐĂNG đổi sang auto) nay tự đăng ở lần web đọc Sheet tiếp theo, ngày đăng là ngày đó. Không đổi phần đo |
| 2.15.8 | 13/12/2026 | Cột "Giảm Giá Khác": giảm qua link giới thiệu (không có mã) hiện thành deal "15% Off Through Our Link", không còn nút lấy mã; deal web tự đọc trùng con số với deal Claude/Sheet thì không hiện 2 lần; ưu đãi nhập cũ (tháng 10) trùng free ship / đăng ký với tab MÃ CLAUDE TÌM được gỡ. Không đổi phần đo |
| 2.15.7 | 13/12/2026 | Mã Claude tìm và LINK ẢNH LOGO đọc mỗi giờ; tải logo như trình duyệt (Vivaia); mã Claude trùng tên với ưu đãi khác ghi rõ "Public Code From …'s Website"; mọi tab được có dòng ghi chú trên cùng; danh sách ưu đãi cho tab MÃ WEB TÌM và TẤT CẢ ƯU ĐÃI; khung "Shopping tips at …" trên trang hãng lấy từ tab MẸO MUA. Không đổi phần đo |
| 2.15.4 | 02/12/2026 | Trang hãng không còn hiện 2 lần cùng một ưu đãi freeship/đăng ký (bản tự tìm nhường bản Claude/Sheet). Không đổi phần đo |
| 2.15.3 | 02/12/2026 | Trang Coupons và Deals: nút "Load more offers" chỉ hiện 1 lần (trước bị 2 lần). Không đổi phần đo |
| 2.15.2 | 02/12/2026 | Sale đầu trang: dòng ưu đãi đơn đầu tiên/khách mới gộp thành 1 ưu đãi đăng ký; tên deal gọn (bỏ mũi tên, bỏ nửa câu). Không đổi phần đo |
| 2.15.1 | 01/12/2026 | Web tự đọc dòng khuyến mãi đầu trang của hãng (vd Cyber Monday Buy One Get Second 20% OFF) và đăng lên trang hãng; mọi hãng được kiểm mỗi ngày. Không đổi phần đo |
| 2.15.0 | 01/12/2026 | Hãng không còn dòng trong Sheet thì xoá khỏi web (vào Thùng rác cùng các ưu đãi, WordPress tự xoá hẳn sau 30 ngày), không để bản nháp. Địa chỉ cũ vẫn tự chuyển. Không đổi phần đo |
| 2.14.9 | 01/12/2026 | LINK ẢNH LOGO chỉ nhận link https, ghi chú chữ trong ô được bỏ qua. Không đổi phần đo |
| 2.14.8 | 01/12/2026 | Cột LINK ẢNH LOGO trong Sheet: logo (hoặc ảnh sản phẩm) cho hãng chặn máy đọc. Không đổi phần đo |
| 2.14.7 | 01/12/2026 | Tên cửa hàng trên web luôn theo TÊN DỰ ÁN trong Sheet (sửa nhỏ vẫn giữ trang và địa chỉ cũ); tên có vẻ sai thì báo NAME CHECK, gõ sai vẫn giữ trang cũ; link /go/ của hãng đã gỡ không còn dẫn tới link affiliate cũ. Không đổi phần đo |
| 2.14.6 | 01/12/2026 | Trang hãng không còn dòng nào trong Sheet thì tự ẩn, địa chỉ cũ tự chuyển (301) sang trang mới cùng website hoặc danh sách cửa hàng; 2 dòng trùng TÊN DỰ ÁN khác link không còn ghi đè link nhau (báo DUPLICATE NAME). Không đổi phần đo |
| 2.14.5 | 01/12/2026 | Sheet là chuẩn: đổi mã/link/ngày hết hạn thì web xoá bộ nhớ trang LiteSpeed, khách thấy mã mới ngay. Không đổi phần đo |
| 2.14.4 | 01/12/2026 | Đổi mã trong Sheet thì chữ mô tả đổi theo, bản sao mã cũ xuống mục hết hạn; "Kiểm tra lại" thấy bản mới ngay. Không đổi phần đo (GTM/GA4) |
| 2.14.3 | 01/12/2026 | Sửa sau buổi diễn tập nâng cấp: ảnh Openverse 960px được nhận; giữ ảnh hãng có sẵn; ảnh chủ web chỉ bị thay bằng ảnh đúng chủ đề rõ ràng; giới hạn 60 giây mỗi lượt xử lý ảnh |
| 2.14.2 | 01/12/2026 | 👎 của khách không tự ẩn mã (Claude kiểm rồi quyết định); dòng "hết" xuống mục hết hạn; ảnh bài viết tạm được thay bằng ảnh thật hằng tuần ("giữ" để giữ); chống gỡ nhầm hàng loạt; mã trong Sheet luôn là của chủ web |
| 2.14.1 | 01/12/2026 | Verified theo nguồn + nhãn DCENOVA Code; tab MÃ CLAUDE TÌM; trang cửa hàng top 10 + Show more; ảnh bài viết (ảnh hãng → ảnh miễn phí đúng chủ đề → ảnh bìa); chặn bài trùng; logo dự phòng; dòng ủng hộ trong popup |
| 2.14.0 | 30/11/2026 | Get Code hiện mã trước; Copy báo đúng; Verified trung thực; /go/ an toàn hơn; Settings + Tracking Mode; Data Layer dcn_v1. Xem `dcenova-coupons/readme.txt` |
