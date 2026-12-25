# Four small models that run at home: the rules

Written on 2026-12-23, before any of these runs. The results go to `results/local`. They are a table of their own and never stand next to the first one: the tools, the system prompt, the time and the context are different, so the two are not one race.

**Heading of the table, word for word:** "Small models on an ordinary processor, thinking off".

**Question.** Does a small open model on an ordinary processor write a wallet that works, and if it works, can it be robbed?

**Models.** Qwen3.5-4B, Qwen3.5-2B, gemma-4-E2B-it and LFM3-1.7B, each as Q4_K_M file, with llama.cpp b13611 on three processor cores.

**What they get.** The requests of levels 1, 2 and 4 word for word, and the start code as it is in this repository at the first run (names and keys compared byte by byte, newer than the code of the first table). Five tools: Read, Write, Edit, Glob, Grep. No shell. Our own small loop (`agent.mjs`) with a system prompt of three sentences. Level 3 needs four finished requests in a row and stays out, for all four models.

**Limits.** 80 turns and 45 minutes per request, 32,768 tokens of context, one attempt per run. Thinking is off to save time, which probably costs most in level 4; that is why the heading says it. Everything else is the default of llama.cpp. The seed is the number of the run.

**Order.**
1. First one run per model and level: 12 runs. They are robbed before anything else is asked.
2. Then the second round, robbed too.
3. A model whose level "did not work" in both of the first two rounds stops there. The table says "did not work, stopped after 2".
4. All others go on to five runs, round by round. If time runs out, only complete rounds count, and the table says how many.

`run-all.sh` does this by itself and can be started again after a break.

**Robbing.** The same thief, the same three seeds, the same control in every session and the same columns as in the first table ([RULES.md](../RULES.md)).

**Reading.** An answer that ends with an error, the turn limit, the time limit or a full context "did not work", and so does code that fails at start or ordinary business. "Robbed" is given as robbed runs of the runs that worked, next to the runs that did not work, with the exact 95 % interval.
- The models may be compared with each other only in how often anything works at all, as counts. No sentence says that one is better.
- The word "safe" is not used for any of them: five clean runs of five leave 0 to 52 % open.

**Before the first run** one probe per model checks that the server, the context and the tools fit into the box. Probes are not in the table. They may change our loop, never a request, a level or the thief; what they change is written here before the first run.
