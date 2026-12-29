# 04 Check

The PHP checker renders every version with two seeds. It tests full credit, wrong
answers and blanks for automatic parts. Written responses must enter the teacher
queue and blanks must score zero. Only an independent reader can assess whether
the task and the key make instructional sense.

1. Run `sh authoring/tools/check.sh "$W" --blind --report` for the full batch.
   To limit the request, append IDs or prefixes. Each must match. The report
   records the exact checked IDs. Inspect failures and warnings privately.
2. Give an independent reader only `$W/review/blind.txt`. Ask for its complete
   `Packet` line followed by one `ID|version|part|answer` row per requested entry.
   Ask for separate prose notes on ambiguity, missing information or giveaway
   options. Keep the replies in `$W/review/answers-<reader>.txt`.
3. Run `python3 authoring/tools/compare.py "$W" "$W/review/answers-<reader>.txt"`
   using the same local PHP image. It checks the packet, keys and input hashes,
   then replays the independent responses with the displayed versions and option
   order. Different equivalent expressions can earn credit. A missing, extra or
   duplicate row cannot pass. Legacy unmanaged files without a packet header
   retain a conservative text comparison.
4. Resolve every disagreement from the private source and document the decision.
   Have a fresh reader check corrections. Review written responses, drawings,
   chart readability and keyboard interaction separately. Never count an engine
   check, agreement or a package roundtrip as approval.

Exit status 0 means all submitted automatic parts agree. Status 1 reports a
disagreement or missing or extra responses. Status 2 requires fixing the input
or regenerating the packet. Status 3 means a teacher-only packet. A mixed packet
still reports any teacher parts that need review.

The opaque Packet line changes when any checked input changes, including a
scoring tolerance or invisible help. Always use the current line. Never copy
an old response into a new packet. Keep the previous reply for comparison.

The private `review/packet.json`, `review/keys.txt`, `review/check.json` and
teacher files contain sensitive information. Keep them away from blind readers.
A failed packet generation invalidates the previous packet even if older files are
still on disk. Regenerate a complete packet after edits, including additions to
the batch. Preserve the prior independent review record separately.
