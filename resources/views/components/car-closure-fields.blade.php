<label>Actual closed-out date
    <input type="date" name="closedDate" max="{{ now(config('system.timezone', 'Asia/Manila'))->toDateString() }}" required>
</label>
<label>Signed closure approval reference
    <input type="text" name="approvalReference" maxlength="500" required>
</label>
<label>Closure remarks
    <textarea name="remarks" required maxlength="5000" rows="3"></textarea>
</label>
