<?php

namespace Tests;

interface ConfirmInterface
{

    /**
     * A card that requires confirmation can be confirmed successfully
     */
    function test_can_confirm_transaction_successfully();
    
    /**
     * Handles confirm failure case gracefully
     */
    function test_can_handle_failure_scenerio_gracefully();
}
