<?php

return [
    'auth' => [
        'invalid_credentials' => 'Invalid login ID or password.',
        'inactive_account' => 'This account is inactive. Contact your SuperAdmin.',
        'tl_mobile_only' => 'Team Leaders: please use the mobile app.',
    ],

    'houses' => [
        'created' => 'House :name created.',
        'updated' => 'House :name updated.',
        'toggled' => 'House :name :verb.',
        'soft_deleted' => 'House :name moved to deleted houses.',
        'already_active' => 'House :name is already active.',
        'restored' => 'House :name restored.',
        'guard_has_stock' => ':name still holds :weight kg. Move the stock before :action.',
        'guard_has_active_tls' => ':name still has :count active Team Leader(s) assigned. Reassign them before :action.',
    ],

    'departments' => [
        'created' => 'Department :name created.',
        'updated' => 'Department :name updated.',
        'toggled' => 'Department :name :verb.',
        'soft_deleted' => 'Department :name moved to deleted departments.',
        'already_active' => 'Department :name is already active.',
        'restored' => 'Department :name restored.',
        'guard_has_tls' => ':name still has :count assigned Team Leader(s). Reassign them before :action.',
        'tl_only_links' => 'Department and house links can only be assigned to Team Leaders.',
        'links_updated' => 'Links updated for :name.',
    ],

    'users' => [
        'created' => 'User :name created.',
        'updated' => 'User :name updated.',
        'toggled' => 'User :name :verb.',
        'soft_deleted' => 'User :name moved to deleted users.',
        'already_active' => 'User :name is already active.',
        'restored' => 'User :name restored.',
        'password_reset' => 'Password reset for :name.',
        'cannot_deactivate_self' => 'You cannot deactivate your own account.',
        'cannot_delete_self' => 'You cannot delete your own account.',
    ],

    'permissions' => [
        'role_matrix_saved' => 'Role permissions saved.',
        'user_updated' => 'Permissions updated for :name.',
        'house_updated' => 'Permissions updated for :name.',
    ],

    'products' => [
        'created' => 'Product :name saved.',
        'updated' => 'Product :name updated.',
        'invalid_product' => 'Selected product is invalid or inactive.',
        'invalid_variant' => 'Selected variant does not belong to the chosen product or is inactive.',
        'invalid_colour' => 'Selected colour does not belong to the chosen variant or is inactive.',
    ],

    'product_import' => [
        'uploaded' => 'File :filename uploaded (:count rows). Match columns to preview.',
        'previewed' => 'Preview ready: :valid valid row(s), :problems problem row(s).',
        'confirmed' => 'Products imported successfully.',
        'empty_sheet' => 'The uploaded sheet must include a header row and at least one data row.',
        'max_rows_exceeded' => 'Spreadsheet exceeds the maximum allowed limit of :max_rows data rows.',
        'unauthorized_batch' => 'You do not have access to this import batch.',
        'row_missing_code' => 'Product code is missing',
        'row_missing_name' => 'Product name is missing',
        'row_missing_variant' => 'Variant is missing',
        'row_missing_colour' => 'Colour is missing',
        'row_duplicate' => 'Duplicate product/variant/colour row in sheet',
    ],

    'parties' => [
        'created' => ':name saved.',
        'updated' => ':name updated.',
    ],

    'delivery_persons' => [
        'created' => ':name saved.',
        'updated' => ':name updated.',
    ],

    'stock' => [
        'correction_appended' => 'Correction row appended to Stock History.',
        'reason_required' => 'A reason is required when posting a stock ledger correction.',
        'zero_delta' => 'Correction must adjust quantity or weight.',
        'negative_balance' => 'Correction would make raw stock negative.',
        'raw_added' => 'Added :weight kg (:qty units) to :house.',
        'raw_updated' => 'Stock balance updated for :product at :house.',
        'raw_cleared' => 'Cleared stock balance for :product at :house.',
        'no_change' => 'New quantity and weight match the current balance.',
        'negative_target' => 'Target quantity and weight cannot be negative.',
        'already_zero' => 'Stock balance for this item is already zero.',
        'add_positive_required' => 'Enter a weight greater than zero or a positive quantity to add stock.',
        'permission_denied' => 'You do not have permission to manage raw stock.',
    ],

    'approvals' => [
        'slip_updated' => 'Slip #:slip updated.',
        'self_decide_forbidden' => 'You cannot approve or reject a slip you created.',
        'no_permission' => 'You do not have permission to perform this slip decision.',
        'no_remaining_weight' => 'This slip has no remaining weight left to decide.',
        'invalid_approved_weight' => 'Approved weight must be greater than zero and cannot exceed remaining weight.',
        'reject_reason_required' => 'A reason is required when rejecting a slip.',
        'no_held_weight' => 'There is no held weight to resolve on this slip.',
        'held_weight_mismatch' => 'Resolved approved and rejected weights must equal the held weight.',
        'held_reject_reason_required' => 'A reason is required when rejecting held weight.',
        'unsupported_action' => 'Unsupported slip decision action.',
    ],

    'tl_api' => [
        'house_forbidden' => 'You are not assigned to this house.',
        'mix_requires_slips' => 'At least one approved slip is required to create a mix batch.',
        'mix_negative_output' => 'Output weight cannot be negative.',
        'mix_invalid_slip' => 'Slip #:slip is not valid for the selected house.',
        'mix_zero_weight' => 'Weight used from each slip must be greater than zero.',
        'mix_output_exceeds_used' => 'Output weight cannot exceed total weight used (wastage cannot be below zero).',
        'transfer_forbidden_source' => 'You are not assigned to the source house.',
        'transfer_zero_weight' => 'Transfer weight must be greater than zero.',
        'transfer_destination_required' => 'Destination house is required for a house transfer.',
        'transfer_same_house' => 'Destination house must differ from source house.',
        'transfer_client_required' => 'Client is required for a client sale transfer.',
        'transfer_confirm_type' => 'Only house-to-house transfers require destination receipt confirmation.',
        'transfer_forbidden_destination' => 'You are not assigned to the destination house for this transfer.',
        'transfer_not_in_transit' => 'Transfer is not currently in transit.',
    ],
];
