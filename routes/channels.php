<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('whatsapp-account.{accountId}.inbox', function ($user) {
    return $user !== null;
});

Broadcast::channel('conversation.{contactId}', function ($user) {
    return $user !== null;
});
