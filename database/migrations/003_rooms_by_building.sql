-- BR03/BR05. Áp dụng sau 002, khi các thao tác ghi phòng đã tạm dừng.
-- Trước khi nâng cấp dữ liệu cũ, kiểm tra trùng mã đã chuẩn hóa trong từng tòa nhà.
ALTER TABLE floors ADD UNIQUE KEY uq_floors_id_building (id, building_id);

ALTER TABLE rooms
    ADD COLUMN building_id INT NULL AFTER floor_id,
    ADD COLUMN room_code_key VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
        GENERATED ALWAYS AS (UPPER(TRIM(room_code))) VIRTUAL AFTER room_code;

UPDATE rooms AS r
JOIN floors AS f ON f.id = r.floor_id
SET r.building_id = f.building_id;

ALTER TABLE rooms
    ADD CONSTRAINT fk_rooms_floor_building FOREIGN KEY (floor_id, building_id) REFERENCES floors(id, building_id),
    ADD UNIQUE KEY uq_rooms_building_code (building_id, room_code_key),
    DROP INDEX room_code;
