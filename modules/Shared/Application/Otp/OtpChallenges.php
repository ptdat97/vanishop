<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Otp;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpIssued;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpRejected;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\OtpSenders;
use Modules\Shared\Domain\Otp\OtpCode;
use Modules\Shared\Domain\Otp\OtpLimits;
use Modules\Shared\Persistence\Models\OtpChallenge;
use Modules\Shared\Support\ExternalCalls;

/**
 * Chống dò mã và chống bơm tin nhắn: giới hạn theo `subject` và IP, phải đợi giữa hai lần xin, số lần nhập sai mỗi mã, mã mới
 * huỷ mã cũ. Băm gắn với đúng lần xác thực nên mã không chuyển được sang số, việc hay nhóm tài khoản khác.
 */
final class OtpChallenges implements OneTimeCodes
{
    /** Số mẫu để hỏi kênh có phục vụ số điện thoại không; không gửi gì tới số này. */
    private const string ANY_PHONE = '+84900000000';

    /**
     * @param  array<string, OtpLimits>  $limits  theo OtpAudience::value
     */
    public function __construct(
        private readonly OtpSenders $senders,
        private readonly string $secret,
        private readonly array $limits,
    ) {}

    public function canReach(OtpRecipient $recipient): bool
    {
        return $this->sendersFor($recipient) !== [];
    }

    public function reachesPhones(): bool
    {
        return $this->canReach(new OtpRecipient(self::ANY_PHONE));
    }

    public function issue(OtpRequest $request): OtpIssued
    {
        $limits = $this->limits[$request->audience->value];
        $phoneKey = "otp:{$request->audience->value}:subject:{$request->subject}";
        $ipKey = "otp:{$request->audience->value}:ip:{$request->ip}";
        foreach ([$phoneKey => $limits->perPhone, $ipKey => $limits->perIp] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw OtpRejected::rateLimited(RateLimiter::availableIn($key));
            }
        }
        $senders = $this->sendersFor($request->recipient);
        if ($senders === []) {
            throw OtpRejected::unavailable();
        }

        // `add` là một thao tác nguyên tử: hai yêu cầu cùng lúc chỉ một yêu cầu được gửi.
        $cooldownKey = "otp:{$request->audience->value}:{$request->purpose->value}:cooldown:{$request->subject}";
        if ($limits->cooldown > 0 && ! Cache::add($cooldownKey, now()->getTimestamp() + $limits->cooldown, $limits->cooldown)) {
            throw OtpRejected::rateLimited((int) Cache::get($cooldownKey) - now()->getTimestamp());
        }
        RateLimiter::hit($phoneKey, $limits->window);
        RateLimiter::hit($ipKey, $limits->window);

        $code = OtpCode::generate();
        $challenge = $this->open($request, $code, $limits);

        ExternalCalls::guard('otp.send');
        foreach ($senders as $sender) {
            try {
                $reference = $sender->send($request->recipient, $code, $request->purpose);
            } catch (OtpDeliveryFailed $exception) {
                Log::warning('Gửi mã một lần thất bại, thử kênh khác.', ['channel' => $sender->channel(), 'error' => $exception->getMessage()]);

                continue;
            }
            $challenge->update(['channel' => $sender->channel(), 'provider_reference' => $reference, 'sent_at' => now()]);
            // Người dùng có thể nhập mã trước khi kênh trả lời: không kéo trạng thái đã xác thực về "đã gửi".
            OtpChallenge::query()->whereKey($challenge->id)->where('status', OtpChallenge::PENDING)->update(['status' => OtpChallenge::SENT]);

            return new OtpIssued($challenge->public_id, $sender->channel(), $limits->ttl, $limits->cooldown);
        }

        $challenge->update(['status' => OtpChallenge::FAILED]);
        Cache::forget($cooldownKey);

        throw OtpRejected::unavailable();
    }

    public function verify(OtpAudience $audience, OtpPurpose $purpose, string $subject, string $code): void
    {
        $this->consume($audience, $purpose, $code, fn (Builder $query): Builder => $query->where('subject', $subject));
    }

    public function verifyChallenge(OtpAudience $audience, OtpPurpose $purpose, string $challengeId, string $code): string
    {
        return $this->consume($audience, $purpose, $code, fn (Builder $query): Builder => $query->where('public_id', $challengeId));
    }

    private function open(OtpRequest $request, string $code, OtpLimits $limits): OtpChallenge
    {
        return DB::transaction(function () use ($request, $code, $limits): OtpChallenge {
            $previous = OtpChallenge::query()->where('audience', $request->audience->value)->where('subject', $request->subject)
                ->where('purpose', $request->purpose->value);
            $resends = (clone $previous)->where('created_at', '>', now()->subSeconds($limits->window))->count();
            $previous->whereIn('status', OtpChallenge::OPEN)->update(['status' => OtpChallenge::EXPIRED]);

            $id = $request->challengeId ?? (string) Str::ulid();

            return OtpChallenge::query()->create([
                'public_id' => $id, 'audience' => $request->audience->value, 'purpose' => $request->purpose->value, 'subject' => $request->subject,
                'code_hash' => $this->hash($request->audience->value, $request->purpose->value, $id, $request->subject, $code),
                'status' => OtpChallenge::PENDING, 'attempts' => 0, 'resend_count' => $resends, 'ip' => $request->ip,
                'expires_at' => now()->addSeconds($limits->ttl),
            ]);
        });
    }

    /**
     * Khoá dòng khi kiểm: hai lần nhập cùng một mã đúng chỉ một lần được nhận.
     *
     * @param  callable(Builder<OtpChallenge>): Builder<OtpChallenge>  $which
     */
    private function consume(OtpAudience $audience, OtpPurpose $purpose, string $code, callable $which): string
    {
        $subject = ! OtpCode::isWellFormed($code) ? null : DB::transaction(function () use ($audience, $purpose, $code, $which): ?string {
            $challenge = $which(OtpChallenge::query()->where('audience', $audience->value)->where('purpose', $purpose->value))
                ->whereIn('status', OtpChallenge::OPEN)->latest('id')->lockForUpdate()->first();
            if ($challenge === null) {
                return null;
            }
            if ($challenge->expires_at->isPast()) {
                $challenge->update(['status' => OtpChallenge::EXPIRED]);

                return null;
            }
            if (! hash_equals($challenge->code_hash, $this->hash($challenge->audience, $challenge->purpose, $challenge->public_id, $challenge->subject, $code))) {
                $attempts = $challenge->attempts + 1;
                $challenge->update([
                    'attempts' => $attempts,
                    'status' => $attempts >= $this->limits[$audience->value]->maxAttempts ? OtpChallenge::LOCKED : $challenge->status,
                ]);

                return null;
            }
            $challenge->update(['status' => OtpChallenge::VERIFIED, 'verified_at' => now()]);

            return $challenge->subject;
        });

        return $subject ?? throw OtpRejected::invalid();
    }

    private function hash(string $audience, string $purpose, string $challengeId, string $subject, string $code): string
    {
        return OtpCode::hash($this->secret, "{$audience}|{$purpose}|{$challengeId}|{$subject}", $code);
    }

    /**
     * @return list<OtpSender> kênh dùng được, priority giảm dần
     */
    private function sendersFor(OtpRecipient $recipient): array
    {
        $senders = array_values(array_filter($this->senders->active(), fn (OtpSender $sender): bool => $sender->isAvailable($recipient)));
        usort($senders, fn (OtpSender $a, OtpSender $b): int => $b->priority() <=> $a->priority());

        return $senders;
    }
}
