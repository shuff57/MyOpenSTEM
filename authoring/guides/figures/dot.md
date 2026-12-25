Index: dot | a small numeric data set, value by value | chartdata "2,3,3,5" (raw values), charttitle (axis label), chartwidth (step, default 1)

## Rules

- At most about 40 values over a short range (60 steps or fewer). Every value sits on a step of the axis.
- Each dot is one observation; ask for counts, mode, median or shape.

## Question code

    loadlibrary("stats")
    $graph = dotplot($data,"Books read",1,2,340,160)     // dot step, label step, width, height

- Set a label step so numbers do not collide (about 10 labels).

## App fields

`chart`: "dot". `chartdata`: raw values. `charttitle`: axis label. `chartwidth`: the step between positions.
