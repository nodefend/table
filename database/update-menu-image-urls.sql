-- Chọn cơ sở dữ liệu TableFlow đang dùng trước khi chạy file này.
-- Chỉ cập nhật image_url của món mẫu có cả ID và tên khớp. Có thể chạy lại.
SET NAMES utf8mb4;

UPDATE menu_items AS item
JOIN (
    SELECT 1 AS id, 'Gỏi cuốn' AS dish_name, 'assets/images/menu/vietnamese/goi-cuon.webp' AS image_url
    UNION ALL SELECT 2, 'Chả giò', 'assets/images/menu/vietnamese/cha-gio.webp'
    UNION ALL SELECT 3, 'Bánh hỏi nem chua', 'assets/images/menu/vietnamese/banh-hoi-nem-chua.webp'
    UNION ALL SELECT 4, 'Gỏi tai heo', 'assets/images/menu/vietnamese/goi-tai-heo.webp'
    UNION ALL SELECT 5, 'Bánh Khọt Vũng Tàu', 'assets/images/menu/vietnamese/banh-khot-vung-tau.webp'
    UNION ALL SELECT 6, 'Bánh xèo', 'assets/images/menu/vietnamese/banh-xeo.webp'
    UNION ALL SELECT 7, 'Bún đậu mắm tôm', 'assets/images/menu/vietnamese/bun-dau-mam-tom.webp'
    UNION ALL SELECT 8, 'Bún chả', 'assets/images/menu/vietnamese/bun-cha.webp'
    UNION ALL SELECT 9, 'Phở bò', 'assets/images/menu/vietnamese/pho-bo.webp'
    UNION ALL SELECT 10, 'Lẩu gà lá é', 'assets/images/menu/vietnamese/lau-ga-la-e.webp'
    UNION ALL SELECT 11, 'Vịt quay 7 vị Cao Bằng', 'assets/images/menu/vietnamese/vit-quay-7-vi-cao-bang.webp'
    UNION ALL SELECT 12, 'Hủ Tiếu Mỹ Tho', 'assets/images/menu/vietnamese/hu-tieu-my-tho.webp'
    UNION ALL SELECT 13, 'Samosa', 'assets/images/menu/indian/samosa.webp'
    UNION ALL SELECT 14, 'Paneer Tikka', 'assets/images/menu/indian/paneer-tikka.webp'
    UNION ALL SELECT 15, 'Butter Chicken', 'assets/images/menu/indian/butter-chicken.webp'
    UNION ALL SELECT 16, 'Chicken Biryani', 'assets/images/menu/indian/chicken-biryani.webp'
    UNION ALL SELECT 17, 'Palak Paneer', 'assets/images/menu/indian/palak-paneer.webp'
    UNION ALL SELECT 18, 'Som Tam', 'assets/images/menu/thai/som-tam.webp'
    UNION ALL SELECT 19, 'Tod Mun Pla', 'assets/images/menu/thai/tod-mun-pla.webp'
    UNION ALL SELECT 20, 'Pad Thai', 'assets/images/menu/thai/pad-thai.webp'
    UNION ALL SELECT 21, 'Tom Yum Goong', 'assets/images/menu/thai/tom-yum-goong.webp'
    UNION ALL SELECT 22, 'Thai Green Curry', 'assets/images/menu/thai/thai-green-curry.webp'
    UNION ALL SELECT 23, 'Chè hạt sen', 'assets/images/menu/desserts/che-hat-sen.webp'
    UNION ALL SELECT 24, 'Chè khúc bạch', 'assets/images/menu/desserts/che-khuc-bach.webp'
    UNION ALL SELECT 25, 'Bánh flan', 'assets/images/menu/desserts/banh-flan.webp'
    UNION ALL SELECT 26, 'Xôi xoài', 'assets/images/menu/desserts/xoi-xoai.webp'
    UNION ALL SELECT 27, 'Gulab Jamun', 'assets/images/menu/desserts/gulab-jamun.webp'
    UNION ALL SELECT 28, 'Kulfi', 'assets/images/menu/desserts/kulfi.webp'
    UNION ALL SELECT 29, 'Trà đào cam sả', 'assets/images/menu/drinks/tra-dao-cam-sa.webp'
    UNION ALL SELECT 30, 'Trà vải', 'assets/images/menu/drinks/tra-vai.webp'
    UNION ALL SELECT 31, 'Nước cam ép', 'assets/images/menu/drinks/nuoc-cam-ep.webp'
    UNION ALL SELECT 32, 'Nước ép dưa hấu', 'assets/images/menu/drinks/nuoc-ep-dua-hau.webp'
    UNION ALL SELECT 33, 'Cà phê sữa đá', 'assets/images/menu/drinks/ca-phe-sua-da.webp'
    UNION ALL SELECT 34, 'Trà sữa Thái', 'assets/images/menu/drinks/tra-sua-thai.webp'
    UNION ALL SELECT 35, 'Mango Lassi', 'assets/images/menu/drinks/mango-lassi.webp'
    UNION ALL SELECT 36, 'Nước suối', 'assets/images/menu/drinks/nuoc-suoi.webp'
) AS images ON item.id = images.id AND CAST(item.name AS BINARY) = CAST(images.dish_name AS BINARY)
SET item.image_url = images.image_url
WHERE NOT (CAST(item.image_url AS BINARY) <=> CAST(images.image_url AS BINARY));

SELECT ROW_COUNT() AS updated_menu_images;
