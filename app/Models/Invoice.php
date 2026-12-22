<?php

namespace App\Model;

final class Invoice
{
    private ?int $id = null;
    private ?string $invoice_code = null;
    private ?string $public_token = null;
    private ?int $contract_id = null;
    private ?int $room_id = null;
    private ?int $utility_reading_id = null;
    private ?int $billing_month = null;
    private ?int $billing_year = null;
    private ?int $actual_stay_days = null;
    private ?string $room_amount = null;
    private ?string $utility_amount = null;
    private ?string $service_amount = null;
    private ?string $previous_debt = null;
    private ?string $discount_or_deduction = null;
    private ?string $total_amount = null;
    private ?string $paid_amount = null;
    private ?string $status = null;
    private ?string $due_date = null;
    private ?int $carried_to_invoice_id = null;
    private ?int $issued_by = null;
    private ?string $issued_at = null;
    private ?int $manager_bank_account_id = null;
    private ?string $legacy_bank_id = null;
    private ?string $legacy_bank_account_no = null;
    private ?string $legacy_bank_account_name = null;
    private bool $uses_owner_bank = false;
    private ?string $owner_bank_id = null;
    private ?string $owner_bank_account_no = null;
    private ?string $owner_bank_account_name = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getInvoiceCode(): ?string
    {
        return $this->invoice_code;
    }

    public function setInvoiceCode(?string $invoice_code): self
    {
        $this->invoice_code = $invoice_code;
        return $this;
    }

    public function getPublicToken(): ?string
    {
        return $this->public_token;
    }

    public function setPublicToken(?string $public_token): self
    {
        $this->public_token = $public_token;
        return $this;
    }

    public function getContractId(): ?int
    {
        return $this->contract_id;
    }

    public function setContractId(?int $contract_id): self
    {
        $this->contract_id = $contract_id;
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

    public function getUtilityReadingId(): ?int
    {
        return $this->utility_reading_id;
    }

    public function setUtilityReadingId(?int $utility_reading_id): self
    {
        $this->utility_reading_id = $utility_reading_id;
        return $this;
    }

    public function getBillingMonth(): ?int
    {
        return $this->billing_month;
    }

    public function setBillingMonth(?int $billing_month): self
    {
        $this->billing_month = $billing_month;
        return $this;
    }

    public function getBillingYear(): ?int
    {
        return $this->billing_year;
    }

    public function setBillingYear(?int $billing_year): self
    {
        $this->billing_year = $billing_year;
        return $this;
    }

    public function getActualStayDays(): ?int
    {
        return $this->actual_stay_days;
    }

    public function setActualStayDays(?int $actual_stay_days): self
    {
        $this->actual_stay_days = $actual_stay_days;
        return $this;
    }

    public function getRoomAmount(): ?string
    {
        return $this->room_amount;
    }

    public function setRoomAmount(?string $room_amount): self
    {
        $this->room_amount = $room_amount;
        return $this;
    }

    public function getUtilityAmount(): ?string
    {
        return $this->utility_amount;
    }

    public function setUtilityAmount(?string $utility_amount): self
    {
        $this->utility_amount = $utility_amount;
        return $this;
    }

    public function getServiceAmount(): ?string
    {
        return $this->service_amount;
    }

    public function setServiceAmount(?string $service_amount): self
    {
        $this->service_amount = $service_amount;
        return $this;
    }

    public function getPreviousDebt(): ?string
    {
        return $this->previous_debt;
    }

    public function setPreviousDebt(?string $previous_debt): self
    {
        $this->previous_debt = $previous_debt;
        return $this;
    }

    public function getDiscountOrDeduction(): ?string
    {
        return $this->discount_or_deduction;
    }

    public function setDiscountOrDeduction(?string $discount_or_deduction): self
    {
        $this->discount_or_deduction = $discount_or_deduction;
        return $this;
    }

    public function getTotalAmount(): ?string
    {
        return $this->total_amount;
    }

    public function setTotalAmount(?string $total_amount): self
    {
        $this->total_amount = $total_amount;
        return $this;
    }

    public function getPaidAmount(): ?string
    {
        return $this->paid_amount;
    }

    public function setPaidAmount(?string $paid_amount): self
    {
        $this->paid_amount = $paid_amount;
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

    public function getDueDate(): ?string
    {
        return $this->due_date;
    }

    public function setDueDate(?string $due_date): self
    {
        $this->due_date = $due_date;
        return $this;
    }

    public function getCarriedToInvoiceId(): ?int
    {
        return $this->carried_to_invoice_id;
    }

    public function setCarriedToInvoiceId(?int $carried_to_invoice_id): self
    {
        $this->carried_to_invoice_id = $carried_to_invoice_id;
        return $this;
    }

    public function getIssuedBy(): ?int
    {
        return $this->issued_by;
    }

    public function setIssuedBy(?int $issued_by): self
    {
        $this->issued_by = $issued_by;
        return $this;
    }

    public function getIssuedAt(): ?string
    {
        return $this->issued_at;
    }

    public function setIssuedAt(?string $issued_at): self
    {
        $this->issued_at = $issued_at;
        return $this;
    }

    public function getManagerBankAccountId(): ?int
    {
        return $this->manager_bank_account_id;
    }

    public function setManagerBankAccountId(?int $manager_bank_account_id): self
    {
        $this->manager_bank_account_id = $manager_bank_account_id;
        return $this;
    }

    public function getLegacyBankId(): ?string
    {
        return $this->legacy_bank_id;
    }

    public function setLegacyBankId(?string $legacy_bank_id): self
    {
        $this->legacy_bank_id = $legacy_bank_id;
        return $this;
    }

    public function getLegacyBankAccountNo(): ?string
    {
        return $this->legacy_bank_account_no;
    }

    public function setLegacyBankAccountNo(?string $legacy_bank_account_no): self
    {
        $this->legacy_bank_account_no = $legacy_bank_account_no;
        return $this;
    }

    public function getLegacyBankAccountName(): ?string
    {
        return $this->legacy_bank_account_name;
    }

    public function setLegacyBankAccountName(?string $legacy_bank_account_name): self
    {
        $this->legacy_bank_account_name = $legacy_bank_account_name;
        return $this;
    }

    public function getUsesOwnerBank(): bool
    {
        return $this->uses_owner_bank;
    }

    public function setUsesOwnerBank(bool $uses_owner_bank): self
    {
        $this->uses_owner_bank = $uses_owner_bank;
        return $this;
    }

    public function getOwnerBankId(): ?string
    {
        return $this->owner_bank_id;
    }

    public function setOwnerBankId(?string $owner_bank_id): self
    {
        $this->owner_bank_id = $owner_bank_id;
        return $this;
    }

    public function getOwnerBankAccountNo(): ?string
    {
        return $this->owner_bank_account_no;
    }

    public function setOwnerBankAccountNo(?string $owner_bank_account_no): self
    {
        $this->owner_bank_account_no = $owner_bank_account_no;
        return $this;
    }

    public function getOwnerBankAccountName(): ?string
    {
        return $this->owner_bank_account_name;
    }

    public function setOwnerBankAccountName(?string $owner_bank_account_name): self
    {
        $this->owner_bank_account_name = $owner_bank_account_name;
        return $this;
    }
}
