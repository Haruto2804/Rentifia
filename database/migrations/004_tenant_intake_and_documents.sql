-- BR01/BR08. Tòa nhà tiếp nhận cho hồ sơ trước hợp đồng và khóa truy cập ảnh riêng tư.
ALTER TABLE tenants
    ADD COLUMN intake_building_id INT NULL,
    ADD COLUMN cccd_front_key VARCHAR(64) NULL,
    ADD COLUMN cccd_back_key VARCHAR(64) NULL,
    ADD CONSTRAINT fk_tenants_intake_building FOREIGN KEY (intake_building_id) REFERENCES buildings(id);
