<?php

namespace App\Model;

final class Feedback
{
    private ?int $id = null;
    private ?int $tenant_id = null;
    private ?int $room_id = null;
    private ?int $invoice_id = null;
    private ?string $type = null;
    private ?string $content = null;
    private ?string $attachment_url = null;
    private ?string $status = null;
    private ?string $manager_reply = null;
    private ?int $handled_by = null;
    private string $created_at = '';
    private ?string $updated_at = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getTenantId(): ?int
    {
        return $this->tenant_id;
    }

    public function setTenantId(?int $tenant_id): self
    {
        $this->tenant_id = $tenant_id;
        return $this;
    }

    public function getRoomId(): ?int
    {
        return $this->room_id;
    }

    public function setRoomId(?int $room_id): self
    {
        $this->room_id = $room_id;
        return $this;
    }

    public function getInvoiceId(): ?int
    {
        return $this->invoice_id;
    }

    public function setInvoiceId(?int $invoice_id): self
    {
        $this->invoice_id = $invoice_id;
        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): self
    {
        $this->type = $type;
        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): self
    {
        $this->content = $content;
        return $this;
    }

    public function getAttachmentUrl(): ?string
    {
        return $this->attachment_url;
    }

    public function setAttachmentUrl(?string $attachment_url): self
    {
        $this->attachment_url = $attachment_url;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getManagerReply(): ?string
    {
        return $this->manager_reply;
    }

    public function setManagerReply(?string $manager_reply): self
    {
        $this->manager_reply = $manager_reply;
        return $this;
    }

    public function getHandledBy(): ?int
    {
        return $this->handled_by;
    }

    public function setHandledBy(?int $handled_by): self
    {
        $this->handled_by = $handled_by;
        return $this;
    }

    public function getCreatedAt(): string
    {
        return $this->created_at;
    }

    public function setCreatedAt(string $created_at): self
    {
        $this->created_at = $created_at;
        return $this;
    }

    public function getUpdatedAt(): ?string
    {
        return $this->updated_at;
    }

    public function setUpdatedAt(?string $updated_at): self
    {
        $this->updated_at = $updated_at;
        return $this;
    }
}
