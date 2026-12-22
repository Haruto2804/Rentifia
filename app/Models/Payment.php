<?php

namespace App\Model;

final class Payment
{
    private ?int $id = null;
    private ?string $receipt_code = null;
    private ?int $invoice_id = null;
    private ?string $amount_paid = null;
    private ?string $payment_method = null;
    private ?string $transaction_ref = null;
    private ?int $confirmed_by = null;
    private ?string $paid_at = null;
    private ?string $note = null;
    private ?int $collection_building_id = null;
    private ?string $recipient_role = null;
    private ?int $recipient_manager_id = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getReceiptCode(): ?string
    {
        return $this->receipt_code;
    }

    public function setReceiptCode(?string $receipt_code): self
    {
        $this->receipt_code = $receipt_code;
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

    public function getAmountPaid(): ?string
    {
        return $this->amount_paid;
    }

    public function setAmountPaid(?string $amount_paid): self
    {
        $this->amount_paid = $amount_paid;
        return $this;
    }

    public function getPaymentMethod(): ?string
    {
        return $this->payment_method;
    }

    public function setPaymentMethod(?string $payment_method): self
    {
        $this->payment_method = $payment_method;
        return $this;
    }

    public function getTransactionRef(): ?string
    {
        return $this->transaction_ref;
    }

    public function setTransactionRef(?string $transaction_ref): self
    {
        $this->transaction_ref = $transaction_ref;
        return $this;
    }

    public function getConfirmedBy(): ?int
    {
        return $this->confirmed_by;
    }

    public function setConfirmedBy(?int $confirmed_by): self
    {
        $this->confirmed_by = $confirmed_by;
        return $this;
    }

    public function getPaidAt(): ?string
    {
        return $this->paid_at;
    }

    public function setPaidAt(?string $paid_at): self
    {
        $this->paid_at = $paid_at;
        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $this->note = $note;
        return $this;
    }

    public function getCollectionBuildingId(): ?int
    {
        return $this->collection_building_id;
    }

    public function setCollectionBuildingId(?int $collection_building_id): self
    {
        $this->collection_building_id = $collection_building_id;
        return $this;
    }

    public function getRecipientRole(): ?string
    {
        return $this->recipient_role;
    }

    public function setRecipientRole(?string $recipient_role): self
    {
        $this->recipient_role = $recipient_role;
        return $this;
    }

    public function getRecipientManagerId(): ?int
    {
        return $this->recipient_manager_id;
    }

    public function setRecipientManagerId(?int $recipient_manager_id): self
    {
        $this->recipient_manager_id = $recipient_manager_id;
        return $this;
    }
}
