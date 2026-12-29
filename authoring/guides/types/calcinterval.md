# Intervals with calculated endpoints

Needs: types/interval

## Rules

- Use `calcinterval` for fractions, radicals or other calculations. Give students a
  keyboard example such as `sqrt(3)`. Keep the endpoint values for the task out of the example.
- The engine compares numerical values within tolerance. Accept equivalent calculations.
  Check a different expression for the same endpoint and a nearby wrong value.

## Question code

    $answer = "(-oo,-1/2]U[2,oo)"
    $abstolerance = 0.00000001
    $readerlabel = "Solution set in interval notation"

- Here `-2/4` and `-0.5` both give the first finite endpoint. Explain its inclusion in SOLUTION.
