-- BR02. Mỗi tài khoản Tenant chỉ liên kết một hồ sơ.
ALTER TABLE tenants ADD CONSTRAINT uq_tenants_user_id UNIQUE (user_id);
