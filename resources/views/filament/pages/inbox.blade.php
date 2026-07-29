<x-filament-panels::page>
    <div class="flex h-[70vh] gap-4">
        <div class="flex w-1/3 flex-col overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="space-y-2 border-b border-gray-200 p-3 dark:border-gray-700">
                <select
                    wire:model.live="accountId"
                    class="fi-select-input block w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                >
                    @forelse ($this->accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->display_name ?? $account->display_phone_number }}</option>
                    @empty
                        <option value="">No active accounts</option>
                    @endforelse
                </select>

                <div class="flex gap-3 text-xs">
                    @foreach (['open' => 'Open', 'closed' => 'Closed', 'all' => 'All'] as $value => $label)
                        <button
                            type="button"
                            wire:click="$set('statusFilter', '{{ $value }}')"
                            @class(['font-semibold text-primary-600' => $statusFilter === $value, 'text-gray-500' => $statusFilter !== $value])
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <div class="flex gap-3 text-xs">
                    @foreach (['all' => 'Everyone', 'mine' => 'Mine', 'unassigned' => 'Unassigned'] as $value => $label)
                        <button
                            type="button"
                            wire:click="$set('assignedFilter', '{{ $value }}')"
                            @class(['font-semibold text-primary-600' => $assignedFilter === $value, 'text-gray-500' => $assignedFilter !== $value])
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="flex-1 divide-y divide-gray-200 overflow-y-auto dark:divide-gray-700">
                @forelse ($this->conversations as $conversation)
                    <button
                        type="button"
                        wire:key="conversation-{{ $conversation->id }}"
                        wire:click="selectConversation({{ $conversation->id }})"
                        class="w-full p-3 text-left hover:bg-gray-50 dark:hover:bg-gray-800 {{ $selectedContactId === $conversation->id ? 'bg-gray-100 dark:bg-gray-800' : '' }}"
                    >
                        <div class="flex items-center justify-between">
                            <span class="font-medium">{{ $conversation->name ?? $conversation->wa_id }}</span>
                            @if ($conversation->last_message_at)
                                <span class="text-xs text-gray-400">{{ $conversation->last_message_at->diffForHumans() }}</span>
                            @endif
                        </div>
                        <div class="flex justify-between text-xs text-gray-500">
                            <span>{{ $conversation->assignedUser?->name ?? 'Unassigned' }}</span>
                            <span>{{ ucfirst($conversation->status) }}</span>
                        </div>
                    </button>
                @empty
                    <p class="p-4 text-sm text-gray-500">No conversations match these filters.</p>
                @endforelse
            </div>
        </div>

        <div class="flex flex-1 flex-col overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            @if ($this->selectedContact)
                <div class="flex items-center justify-between border-b border-gray-200 p-3 dark:border-gray-700">
                    <div>
                        <div class="font-medium">{{ $this->selectedContact->name ?? $this->selectedContact->wa_id }}</div>
                        <div class="text-xs text-gray-500">{{ $this->selectedContact->wa_id }}</div>
                    </div>
                    <div class="flex gap-2 text-sm">
                        <x-filament::button size="sm" color="gray" wire:click="assignToMe({{ $this->selectedContact->id }})">
                            Assign to me
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="unassign({{ $this->selectedContact->id }})">
                            Unassign
                        </x-filament::button>
                        @if ($this->selectedContact->isOpen())
                            <x-filament::button size="sm" color="gray" wire:click="closeConversation({{ $this->selectedContact->id }})">
                                Close
                            </x-filament::button>
                        @else
                            <x-filament::button size="sm" color="gray" wire:click="reopenConversation({{ $this->selectedContact->id }})">
                                Reopen
                            </x-filament::button>
                        @endif
                    </div>
                </div>

                <div class="flex-1 space-y-3 overflow-y-auto p-4">
                    @forelse ($this->messages as $message)
                        <div class="flex {{ $message->direction === 'outbound' ? 'justify-end' : 'justify-start' }}">
                            <div
                                class="max-w-[70%] rounded-lg px-3 py-2 text-sm {{ $message->direction === 'outbound' ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-800' }}"
                            >
                                @if ($message->type === 'template')
                                    <p class="italic">Template: {{ $message->template_name }}</p>
                                @else
                                    <p class="whitespace-pre-wrap">{{ $message->body ?? '['.$message->type.']' }}</p>
                                @endif
                                <p class="mt-1 text-[10px] opacity-70">
                                    {{ $message->created_at->format('H:i') }} &middot; {{ ucfirst($message->status) }}
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">No messages yet.</p>
                    @endforelse
                </div>

                <form wire:submit="sendReply" class="flex gap-2 border-t border-gray-200 p-3 dark:border-gray-700">
                    <textarea
                        wire:model="replyBody"
                        rows="1"
                        class="flex-1 rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                        placeholder="{{ $this->selectedContact->isOptedOut() ? 'This contact has opted out' : 'Type a reply...' }}"
                        @disabled($this->selectedContact->isOptedOut())
                    ></textarea>
                    <x-filament::button type="submit" :disabled="$this->selectedContact->isOptedOut()">
                        Send
                    </x-filament::button>
                </form>
            @else
                <div class="flex flex-1 items-center justify-center text-sm text-gray-400">
                    Select a conversation to view messages
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
