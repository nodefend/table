-- TableFlow v2 | demo-today.sql | CHI DUNG CHO DEMO/DEV, khong chay tren DB that.
-- Muc dich: tao 3 luot dat 'confirmed' o HCM01 dang trong khung gio hien tai,
-- de Staff demo ngay luong: check-in -> tao don goi mon -> phu phi VIP 5% -> hoan thanh -> don ban.
--
-- Cach chay (sau schema + seed), tu thu muc goc repo:
--   mysql -u root --default-character-set=utf8mb4 tableflow -e "source database/demo-today.sql"
--
-- Quy tac giu dung nghiep vu:
--   - Chon ban theo branch_code + table_number, khong phu thuoc id tu tang.
--   - Chi them khi ban dang 'available' va KHONG co luot pending/confirmed/checked_in chong gio
--     (khoang nua mo [start_at, end_at)), nen chay lai nhieu lan khong tao luot trung.
--   - Khung 90 phut = RESERVATION_DURATION_MINUTES mac dinh; doi bien .env thi sua @duration.
--   - Khong ghi change_events gia: tai lai trang Staff sau khi chay de lay snapshot moi.
--   - Luot da 'confirmed' nen check-in duoc ca ngoai gio mo cua (check-in chi kiem tra
--     start_at <= now < end_at). Hieu luc trong 80 phut sau khi chay.
-- Du lieu gia lap: ten/so dien thoai khong phai khach that.
SET NAMES utf8mb4;
SET time_zone = '+00:00';
START TRANSACTION;

SET @now = UTC_TIMESTAMP(6);
SET @duration = 90;
SET @start = @now - INTERVAL 10 MINUTE;
SET @end = @start + INTERVAL @duration MINUTE;
SET @suffix = DATE_FORMAT(@now, '%m%d%H%i');

INSERT INTO reservations
    (reservation_code, table_id, customer_name, phone, party_size, start_at, end_at, status, note, created_at, updated_at)
SELECT CONCAT('DEMO-T', @suffix, '-', demo.tag), t.id, demo.customer_name, demo.phone, demo.party_size,
       @start, @end, 'confirmed', demo.note, @now, @now
FROM (
    SELECT 'VIP' AS tag, 'VIP-03' AS table_number, 'Khach Demo VIP' AS customer_name,
           '0000000201' AS phone, 4 AS party_size, 'Demo phu phi VIP 5%' AS note
    UNION ALL
    SELECT 'IN', 'IN-05', 'Khach Demo Indoor', '0000000202', 3, NULL
    UNION ALL
    SELECT 'OUT', 'OUT-04', 'Khach Demo Outdoor', '0000000203', 2, NULL
) AS demo
JOIN branches AS b ON b.branch_code = 'HCM01' AND b.is_active = 1
JOIN restaurant_tables AS t ON t.branch_id = b.id AND t.table_number = demo.table_number
WHERE t.physical_status = 'available'
  AND demo.party_size <= t.capacity
  AND NOT EXISTS (
      SELECT 1 FROM reservations AS r
      WHERE r.table_id = t.id
        AND r.status IN ('pending', 'confirmed', 'checked_in')
        AND r.start_at < @end AND r.end_at > @start
  );

-- Ket qua de kiem tra: so luot vua them (0 neu ban dang ban hoac da co luot chong gio).
SELECT ROW_COUNT() AS inserted_reservations;

COMMIT;

SELECT r.reservation_code, t.table_number, t.area_type, r.party_size, r.status,
       CONVERT_TZ(r.start_at, '+00:00', '+07:00') AS start_vn,
       CONVERT_TZ(r.end_at, '+00:00', '+07:00') AS end_vn
FROM reservations AS r
JOIN restaurant_tables AS t ON t.id = r.table_id
JOIN branches AS b ON b.id = t.branch_id
WHERE b.branch_code = 'HCM01' AND r.reservation_code LIKE 'DEMO-T%'
  AND r.status IN ('confirmed', 'checked_in') AND r.end_at > @now
ORDER BY t.table_number;
